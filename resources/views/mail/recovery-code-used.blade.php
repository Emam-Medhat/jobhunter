<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><title>{{ __('Security alert: a recovery code was used') }}</title></head>
<body style="font-family:system-ui,sans-serif;line-height:1.6;color:#1e1b3a">
<p>{{ __('Hello :name,', ['name' => $user->name]) }}</p>
<p>{{ __('A recovery code was used to sign in to your account.') }}</p>
<ul>
    <li>{{ __('When: :time', ['time' => \App\Support\Dates::format($at)]) }}</li>
    <li>{{ __('IP address: :ip', ['ip' => $ip ?: __('unknown')]) }}</li>
    <li>{{ trans_choice('Recovery codes left: :count', $remaining, ['count' => $remaining]) }}</li>
</ul>
<p>{{ __('If this was not you, change your password now and generate a new set of recovery codes.') }}</p>
<p style="color:#6b6880">{{ __('This message was sent by Global Job Hunter. It is the only notice you will get for this sign-in.') }}</p>
</body>
</html>
