{{ __('Hello :name,', ['name' => $user->name]) }}

{{ __('A recovery code was used to sign in to your account.') }}

{{ __('When: :time', ['time' => \App\Support\Dates::format($at)]) }}
{{ __('IP address: :ip', ['ip' => $ip ?: __('unknown')]) }}
{{ trans_choice('Recovery codes left: :count', $remaining, ['count' => $remaining]) }}

{{ __('If this was not you, change your password now and generate a new set of recovery codes.') }}
