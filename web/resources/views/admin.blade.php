@extends('auth.layout')
@section('title', 'Administrator Dashboard')
@section('content')
<style>
    section { width:min(1120px,93%); margin:26px auto; padding:0; border:0; background:none }
    body { background:#f4f5f6 }
    .top, .person, .tools { display:flex; align-items:center; justify-content:space-between; gap:12px }
    .panels { display:grid; grid-template-columns:1.7fr 1fr; gap:22px; margin-top:20px; align-items:start }
    article { background:white; border:1px solid #d8dcdf; padding:22px; border-radius:6px; min-width:0 }
    h2 { margin:0 0 12px; font-size:20px }
    small { display:block; color:#52606c; overflow-wrap:anywhere; margin-top:4px }
    details { border-top:1px solid #dfe4e8 }
    summary { cursor:pointer; padding:16px 0; list-style:none }
    summary::after { content:'Manage ▾'; color:#214d76; font-size:14px }
    details[open] summary::after { content:'Close ▴' }
    .person span { flex:1; min-width:0; overflow-wrap:anywhere }
    .person b { font-size:13px; color:#4f5b65; min-width:56px }
    .person .invited { color:#855716 }
    .person .active { color:#256344 }
    .tools { justify-content:flex-start; flex-wrap:wrap; padding-bottom:14px }
    select { width:100%; padding:10px; font:inherit; border:1px solid #89939c; border-radius:4px; background:white }
    .tools select { width:auto; max-width:100% }
    .tools button, .top button { width:auto; margin:0; padding:9px 12px; font-size:14px }
    button.light { color:#214d76; background:white; border:1px solid #a8baca }
    button.stop { color:#942927; background:white; border:1px solid #d6afaf }
    [role=status] { background:white; padding:12px; border-left:4px solid #246747; overflow-wrap:anywhere }
    @media(max-width:850px) {
        section { margin:18px auto }
        .panels { grid-template-columns:1fr; gap:14px }
        .panels article:last-child { order:-1 }
        .top { align-items:flex-start }
        .top button { white-space:nowrap }
        h1 { font-size:22px }
        .person { flex-wrap:wrap }
        .person span { flex-basis:100% }
        article { padding:16px }
    }
</style>

<div class="top">
    <div>
        <h1>Administrator Dashboard</h1>
        <small>{{ $user->name }} · Email verified</small>
    </div>

</div>

@if(session('notice')) <p role="status">{{ session('notice') }}</p> @endif
@if($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif

<div class="panels">
    <article id="dm-staff">
        <h2>Staff accounts</h2>
        @forelse($staff as $s)
            <details>
                <summary class="person">
                    <span>
                        <strong>{{ $s->name }}</strong>
                        <small>{{ $s->role->name }} · {{ $s->email }}</small>
                    </span>
                    @if(!$s->active)
                        <b>Inactive</b>
                    @elseif($s->hasVerifiedEmail())
                        <b class="active">Active</b>
                    @else
                        <b class="invited" data-staff-id="{{ $s->id }}" aria-live="polite">Invited</b>
                    @endif
                </summary>
                <form class="tools" method="POST" action="{{ route('staff.update', $s->id) }}">
                    @csrf
                    @method('PATCH')
                    @if($s->active)
                        <select name="role" aria-label="Role for {{ $s->name }}">
                            <option value="officer" @selected($s->role->code === 'officer')>Government Officer</option>
                            <option value="responder" @selected($s->role->code === 'responder')>Emergency Responder</option>
                        </select>
                        <button name="action" value="role">Save role</button>
                        <button class="light" name="action" value="resend">Resend link</button>
                        <button class="stop" name="action" value="disable"
                                onclick="return confirm('Disable this account and revoke its password?')">Deactivate</button>
                    @else
                        <button name="action" value="enable">Reactivate and send link</button>
                    @endif
                </form>
            </details>
        @empty
            <p>No staff accounts yet. Invite an officer or responder to get started.</p>
        @endforelse
        @if($staff->previousPageUrl()) <a href="{{ $staff->previousPageUrl() }}">Previous</a> @endif
        @if($staff->nextPageUrl()) <a href="{{ $staff->nextPageUrl() }}">Next</a> @endif
    </article>

    <article id="dm-invite">
        <h2>Invite staff</h2>
        <p>Staff set their own password using a link sent to their email.</p>
        <form method="POST" action="{{ route('staff.store') }}">
            @csrf
            <label for="name">Full name</label>
            <input id="name" name="name" maxlength="120" required>
            <label for="email">Email address</label>
            <input id="email" name="email" type="email" maxlength="254" required>
            <label for="role">Role</label>
            <select id="role" name="role" required>
                <option value="">Select a role</option>
                <option value="officer">Government Officer</option>
                <option value="responder">Emergency Responder</option>
            </select>
            <button>Send invitation</button>
        </form>
    </article>
</div>
<script>
(() => {
    let busy = false;
    let timer;

    function stop() {
        clearTimeout(timer);
        document.removeEventListener('visibilitychange', check);
    }

    async function check() {
        clearTimeout(timer);
        if (document.hidden || busy) return;

        const badges = document.querySelectorAll('b.invited[data-staff-id]');
        if (!badges.length) return stop();

        const url = new URL(location.pathname, location.origin);
        badges.forEach(b => url.searchParams.append('ids[]', b.dataset.staffId));

        busy = true;
        try {
            const res = await fetch(url, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                signal: AbortSignal.timeout(10000)
            });

            if (res.redirected || [401, 403, 422].includes(res.status)) return stop();
            if (res.ok) {
                const { active } = await res.json();
                badges.forEach(b => {
                    if (active.includes(b.dataset.staffId)) {
                        b.classList.replace('invited', 'active');
                        b.textContent = 'Active';
                    }
                });
            }
        } catch (error) {
            console.warn('Staff status check failed', error);
        } finally {
            busy = false;
        }

        if (!document.querySelector('b.invited[data-staff-id]')) return stop();
        if (!document.hidden) timer = setTimeout(check, 2000);
    }

    document.addEventListener('visibilitychange', check);
    check();
})();
</script>
@endsection
