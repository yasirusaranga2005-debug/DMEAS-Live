<?php

namespace App\Services;

use App\Models\Incident;
use App\Models\IncidentMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class ReportEvidence
{
    private const MB = 1048576;
    private const EXTENSIONS = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
        'video/mp4' => ['mp4'],
    ];

    // Reserve space for text, multipart headers and the form token.
    public static function limits(): array
    {
        return self::limitsFor(
            ini_parse_quantity(ini_get('upload_max_filesize')),
            ini_parse_quantity(ini_get('post_max_size')),
            (int) ini_get('max_file_uploads'),
            filter_var(ini_get('file_uploads'), FILTER_VALIDATE_BOOL) && class_exists(\finfo::class)
        );
    }

    public static function limitsFor(int $upload, int $post, int $count, bool $enabled): array
    {
        $total = $post > 0 ? min(25 * self::MB, max(0, $post - self::MB)) : 25 * self::MB;
        $single = $upload > 0 ? min($upload, $total) : $total;

        return [
            'count' => $enabled && $single > 0 ? max(0, min(3, $count)) : 0,
            'photo' => min(5 * self::MB, $single),
            'video' => min(20 * self::MB, $single),
            'total' => $total,
        ];
    }

    public static function inspect(array $files, int $expected): array
    {
        $limits = self::limits();
        if (count($files) !== $expected || $expected > $limits['count']) {
            self::reject('Some files were not received. Check the upload limits and select the files again.');
        }

        $items = [];
        $total = 0;
        foreach ($files as $index => $file) {
            $label = 'File '.($index + 1);
            if (!$file instanceof UploadedFile || !$file->isValid() || !$file->getRealPath()) {
                self::reject("$label could not be read. Select it again.");
            }
            $path = $file->getRealPath();
            $size = filesize($path);
            if (!$size || $size > $limits['video'] || ($total += $size) > $limits['total']) {
                self::reject("$label is empty or exceeds the upload limits.");
            }

            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
            $allowed = self::EXTENSIONS[$mime] ?? [];
            if (!in_array(strtolower($file->getClientOriginalExtension()), $allowed, true)) {
                self::reject("$label must be a JPEG, PNG, WebP or MP4 with the correct extension.");
            }

            if ($mime === 'video/mp4') {
                if (!self::hasVideoTrack($path, $size)) {
                    self::reject("$label must be an MP4 containing a video track.");
                }
            } else {
                if ($size > $limits['photo']) {
                    self::reject("$label exceeds the photo size limit.");
                }
                $image = @getimagesize($path);
                if (!$image || ($image['mime'] ?? '') !== $mime || $image[0] < 1 || $image[1] < 1) {
                    self::reject("$label is not a readable photo.");
                }
            }

            $digest = hash_file('sha256', $path);
            if ($digest === false || isset($items[$digest])) {
                self::reject("$label is unreadable or duplicates another file.");
            }
            $items[$digest] = ['file' => $file, 'mime' => $mime, 'extension' => $allowed[0]];
        }

        return $items;
    }

    private static function reject(string $message): never
    {
        throw ValidationException::withMessages(['evidence' => $message]);
    }

    // Inspect container structure without decoding or loading the whole video into memory.
    private static function hasVideoTrack(string $path, int $length): bool
    {
        $stream = fopen($path, 'rb');
        if (!$stream) {
            return false;
        }

        try {
            $budget = 2048;
            $format = $data = $video = false;
            foreach (self::boxes($stream, 0, $length, $budget) as [$type, $start, $end]) {
                if ($type === 'ftyp' && $end - $start >= 8) {
                    $format = true;
                } elseif ($type === 'mdat' && $end > $start) {
                    $data = true;
                } elseif ($type === 'moov') {
                    $video = $video || self::hasVideoHandler($stream, $start, $end, $budget);
                }
            }
            return $format && $data && $video && $budget >= 0;
        } finally {
            fclose($stream);
        }
    }

    // Inside moov, only a trak / mdia / hdlr chain with a video handler counts.
    private static function hasVideoHandler($stream, int $start, int $end, int &$budget, int $depth = 0): bool
    {
        $target = ['trak', 'mdia', 'hdlr'][$depth];
        foreach (self::boxes($stream, $start, $end, $budget) as [$type, $from, $to]) {
            if ($type !== $target) {
                continue;
            }

            if ($type === 'hdlr') {
                if ($to - $from >= 12 && fseek($stream, $from + 8) === 0 && fread($stream, 4) === 'vide') {
                    return true;
                }
            } elseif (self::hasVideoHandler($stream, $from, $to, $budget, $depth + 1)) {
                return true;
            }
        }
        return false;
    }

    private static function boxes($stream, int $from, int $end, int &$budget): \Generator
    {
        while ($from < $end && --$budget >= 0) {
            if ($end - $from < 8 || fseek($stream, $from) !== 0) {
                self::reject('The MP4 structure is incomplete.');
            }
            $header = fread($stream, 8);
            if (strlen($header) !== 8) {
                self::reject('The MP4 header is incomplete.');
            }

            $size = unpack('N', $header)[1];
            $offset = 8;
            if ($size === 1) {
                $wide = fread($stream, 8);
                if (strlen($wide) !== 8 || substr($wide, 0, 4) !== "\0\0\0\0") {
                    self::reject('The MP4 has an invalid box size.');
                }
                $size = unpack('N', substr($wide, 4))[1];
                $offset = 16;
            } elseif ($size === 0) {
                $size = $end - $from;
            }
            if ($size < $offset || $size > $end - $from) {
                self::reject('The MP4 appears truncated. Select another video.');
            }
            yield [substr($header, 4), $from + $offset, $from + $size];
            $from += $size;
        }
    }

    // Call only after the unique incident has been inserted in its transaction.
    public static function saveFor(Incident $incident, array $items): void
    {
        if (!$items) {
            return;
        }

        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Saving evidence requires an incident transaction.');
        }

        // Only the server-issued reference can become a folder name.
        if (!preg_match('/\ADMEAS-[0-9A-Z]{26}\z/', (string) $incident->reference)) {
            throw new \LogicException('Invalid report reference for evidence storage.');
        }

        $disk = Storage::disk('local');
        $folder = 'incident-evidence/'.$incident->reference;
        $path = $disk->path($folder);

        // Reserve a new directory. Never reuse or overwrite a previous upload.
        if (!@mkdir($path, 0700, true)) {
            throw new \RuntimeException('The private report folder already exists or could not be created.');
        }

        $keys = [];
        DB::afterRollBack(static function () use ($disk, $path, &$keys) {
            try {
                // Delete only this attempt's files. rmdir only removes an empty folder.
                if (!$disk->delete($keys) || !@rmdir($path)) {
                    Log::warning('Private evidence cleanup failed after rollback.');
                }
            } catch (\Throwable) {
                Log::warning('Could not clean up a failed evidence upload.');
            }
        });

        foreach ($items as $digest => $item) {
            $kind = $item['mime'] === 'video/mp4' ? 'video' : 'photo';
            $filename = sprintf('%02d-%s.%s', count($keys) + 1, $kind, $item['extension']);
            $key = $folder.'/'.$filename;
            $keys[] = $key;

            if ($disk->putFileAs($folder, $item['file'], $filename, 'private') !== $key
                || hash_file('sha256', $disk->path($key)) !== $digest) {
                throw new \RuntimeException('Unable to store the original evidence file.');
            }

            $media = new IncidentMedia();
            $media->storage_key = $key;
            $media->mime_type = $item['mime'];
            $media->sha256 = $digest;
            $media->created_at = now('UTC');
            if (!$incident->media()->save($media)) {
                throw new \RuntimeException('The evidence record could not be created.');
            }
        }
    }
}
