<?php

namespace App\Livewire\Admin;

use App\Models\Invoice;
use App\Models\Subscription;
use App\Services\AuditLogger;
use App\Services\Billing\Billing;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Internal invoices: issue, mark paid, void. No gateway; these are records only. */
#[Layout('layouts.app')]
class Invoices extends Component
{
    public ?string $message = null;

    public function issue(int $subscriptionId): void
    {
        abort_unless(auth()->user()?->isStaff(), 403);
        $sub = Subscription::where('status', 'active')->findOrFail($subscriptionId);
        $inv = Billing::issueInvoice($sub);
        AuditLogger::log('billing.invoice_issued', null, ['invoice_id' => $inv->id, 'number' => $inv->number, 'user_id' => $sub->user_id]);
        $this->message = "Invoice {$inv->number} issued.";
    }

    public function markPaid(int $id): void
    {
        abort_unless(auth()->user()?->isStaff(), 403);
        $inv = Invoice::where('status', 'open')->findOrFail($id);
        Billing::markPaid($inv);
        AuditLogger::log('billing.invoice_paid', null, ['invoice_id' => $id, 'number' => $inv->number]);
        $this->message = "Invoice {$inv->number} marked paid (internal record, no money moved).";
    }

    public function void(int $id): void
    {
        abort_unless(auth()->user()?->isStaff(), 403);
        $inv = Invoice::where('status', 'open')->findOrFail($id);
        Billing::void($inv);
        AuditLogger::log('billing.invoice_voided', null, ['invoice_id' => $id, 'number' => $inv->number]);
        $this->message = "Invoice {$inv->number} voided.";
    }

    public function render()
    {
        abort_unless(auth()->user()?->isStaff(), 403);

        return view('livewire.admin.invoices', [
            'invoices' => Invoice::with('user:id,email', 'subscription.plan')->latest('id')->limit(50)->get(),
            'activeSubs' => Subscription::with('user:id,email', 'plan')->where('status', 'active')->latest('id')->limit(20)->get(),
        ]);
    }
}
