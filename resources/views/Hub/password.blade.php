@extends('layouts.hub')

@section('content')

<div class="hub-content hub-form hub-dash no-sidebar fullground">

<form method="POST" action="{{ route('hub.account.password') }}" class="hub-form-wrap hub-password" id="hubPasswordForm" data-notify-loading="Changing your password…" autocomplete="on">
    @csrf
    @method('PUT')

    <div class="left">

        <div class="account-details">

            @include('partials.Hub.page-hero', [
                'back' => route('hub.account.index'),
                'tone' => 'account',
                'icon' => 'fa-solid fa-key',
                'title' => 'Change password',
                'text' => 'This also changes your password in the Smart Market app and signs you out of the app on your phones.',
            ])

            <div class="account-detail">

                {{-- the account, for password managers --}}
                <input type="text" name="username" value="{{ $customer->email }}" autocomplete="username" hidden style="display:none">

                @error('current_password', 'passwordUpdate')
                    <small class="form-error">{{ $message }}</small>
                @enderror
                <span>
                    <h4>Current password</h4>
                    <input type="password" name="current_password" autocomplete="current-password" required autofocus>
                </span>

                @error('password', 'passwordUpdate')
                    <small class="form-error">{{ $message }}</small>
                @enderror
                <span>
                    <h4>New password</h4>
                    <input type="password" name="password" autocomplete="new-password" minlength="8" required>
                </span>
                <small class="pass-hint">At least 8 characters.</small>

                <label class="pass-show">
                    <input type="checkbox" id="hubPasswordShow"> Show passwords
                </label>

            </div>

        </div>

    </div>

    <div class="button submit-data">
        <button type="submit">Change password</button>
    </div>

</form>

</div>

<script>
    // show / hide both password fields
    (() => {
        const box = document.getElementById('hubPasswordShow');
        if (!box) return;
        box.addEventListener('change', () => {
            document.querySelectorAll('#hubPasswordForm input[name$="password"]').forEach((i) => { i.type = box.checked ? 'text' : 'password'; });
        });
    })();
</script>

@endsection
