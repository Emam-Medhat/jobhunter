<?php

namespace App\Livewire\Admin;

use App\Services\AuditLogger;
use App\Services\Sources\SourceCredentials;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Credentials extends Component
{
    public array $values = [];       // values['usajobs']['key'] etc, cleared after every save
    public string $password = '';
    public ?string $message = null;

    public function save(string $source): void
    {
        abort_unless(auth()->user()->can('sources.manage') && isset(SourceCredentials::FIELDS[$source]), 403);
        if (! Hash::check($this->password, auth()->user()->password)) {
            $this->addError('password', 'Your password is required to change provider keys.');
            $this->password = '';

            return;
        }
        $changed = [];
        foreach (array_keys(SourceCredentials::FIELDS[$source]) as $name) {
            $v = trim((string) ($this->values[$source][$name] ?? ''));
            if ($v !== '') {
                SourceCredentials::set($source, $name, $v, auth()->id());
                $changed[] = $name;
            }
        }
        $this->values = [];
        $this->password = '';
        $this->resetErrorBag();
        if ($changed) {
            AuditLogger::log('source.credentials_updated', null, ['source' => $source, 'fields' => implode(',', $changed)]);   // names only, never values
            $this->message = ucfirst($source).' credentials saved (encrypted). They cannot be shown again.';
        } else {
            $this->message = 'Nothing entered.';
        }
    }

    public function remove(string $source): void
    {
        abort_unless(auth()->user()->can('sources.manage') && isset(SourceCredentials::FIELDS[$source]), 403);
        if (! Hash::check($this->password, auth()->user()->password)) {
            $this->addError('password', 'Your password is required to change provider keys.');
            $this->password = '';

            return;
        }
        SourceCredentials::forget($source);
        \App\Models\Source::where('key', $source)->update(['enabled' => false, 'credentials_status' => 'missing']);
        AuditLogger::log('source.credentials_removed', null, ['source' => $source]);
        $this->password = '';
        $this->message = ucfirst($source).' credentials removed and the source disabled.';
    }

    public function render()
    {
        abort_unless(auth()->user()->can('sources.manage'), 403);
        $status = [];
        foreach (SourceCredentials::FIELDS as $s => $fields) {
            foreach ($fields as $n => $label) { $status[$s][$n] = SourceCredentials::has($s, $n); }
        }

        return view('livewire.admin.credentials', ['fields' => SourceCredentials::FIELDS, 'status' => $status, 'updated' => collect(array_keys(SourceCredentials::FIELDS))->mapWithKeys(fn ($s) => [$s => SourceCredentials::updatedAt($s)])]);
    }
}
