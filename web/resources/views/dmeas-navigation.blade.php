{{-- Included inside the signed-in header. Every link targets an existing page or panel. --}}
@php
    $dmUser = request()->user();
    $dmCode = $dmUser->role?->code;
    $dmCanReport = $dmUser->active && in_array($dmCode, ['civilian', 'officer'], true);
    $dmStaff = $dmCode === 'admin' && $dmUser->hasVerifiedEmail() && isset($staff);
    $dmLinks = [
        ['Dashboard', 'Home', route('dashboard', ['role' => $dmCode]), 'dashboard', 'M3 10 12 3l9 7v11h-6v-8H9v8H3z'],
    ];
    if ($dmCanReport) {
        $dmLinks[] = ['Report a disaster', 'Report', route('reports.create'), 'reports.create', 'M4 4h16v16H4z M12 8v8M8 12h8'];
        $dmLinks[] = ['My reports', 'My reports', route('my-reports.index'), 'my-reports.index', 'M5 3h14v18H5z M8.5 8h7M8.5 12h7M8.5 16h4'];
    }
    if ($dmStaff) {
        $dmLinks[] = ['Staff accounts', 'Staff', '#dm-staff', null, 'M15 20v-2a5 5 0 0 0-5-5H7a5 5 0 0 0-5 5v2M12 7a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0M16 4a3.5 3.5 0 0 1 0 7m1 3a5 5 0 0 1 5 5v1'];
        $dmLinks[] = ['Invite staff', 'Invite', '#dm-invite', null, 'M16 21v-1a6 6 0 0 0-6-6H8a6 6 0 0 0-6 6v1M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0M19 6v8m-4-4h8'];
    }
    $dmInitials = collect(preg_split('/\s+/u', trim($dmUser->name), -1, PREG_SPLIT_NO_EMPTY))
        ->take(2)->map(fn($part) => mb_strtoupper(mb_substr($part, 0, 1)))->join('');
@endphp
<a class="dm-skip" href="#dm-content">Skip to content</a>
<details class="dm-user" id="dm-user">
    <summary aria-label="Account menu for {{ $dmUser->name }}">
        <span class="dm-avatar" aria-hidden="true">{{ $dmInitials }}</span>
        <span class="dm-user-label">{{ $dmUser->name }}<small>{{ $dmUser->role->name }}</small></span>
        <svg class="dm-caret" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
    </summary>
    <div class="dm-dropdown">
        <b>{{ $dmUser->name }}</b>
        <small>{{ $dmUser->role->name }}</small>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M10 3H4v18h6M9 12h12m-5-5 5 5-5 5"/></svg>
                Sign out
            </button>
        </form>
    </div>
</details>
@if(count($dmLinks) > 1)
    <nav aria-label="Main navigation" class="dm-nav">
        @foreach($dmLinks as [$dmText, $dmShort, $dmUrl, $dmRoute, $dmIcon])
            <a href="{{ $dmUrl }}" @if($dmRoute && request()->routeIs($dmRoute)) aria-current="page" @endif>
                <svg width="21" height="21" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" fill="none" aria-hidden="true"><path d="{{ $dmIcon }}"/></svg>
                <span class="dm-full">{{ $dmText }}</span><span class="dm-short">{{ $dmShort }}</span>
            </a>
        @endforeach
    </nav>
@endif
<script>
(() => {
    const menu = document.getElementById('dm-user');
    const closeOutside = e => { if (menu.open && !menu.contains(e.target)) menu.open = false; };
    document.addEventListener('click', closeOutside);
    document.addEventListener('focusin', closeOutside);
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && menu.open) {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
})();
</script>
