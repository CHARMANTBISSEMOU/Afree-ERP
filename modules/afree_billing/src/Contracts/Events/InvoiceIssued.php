<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Events;

<<<<<<< HEAD
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Str;

final class InvoiceIssued implements ShouldDispatchAfterCommit
{
    public const VERSION = 1;

    public readonly string $eventId;

    public readonly string $occurredAt;

    public function __construct(
        public readonly string $organizationId,
        public readonly string $correlationId,
        public readonly string $invoiceId,
        public readonly string $invoiceNumber,
        public readonly string $orderId,
        public readonly string $customerId,
        public readonly string $currency,
        public readonly string $totalAmount,
    ) {
        $this->eventId = (string) Str::uuid7();
        $this->occurredAt = now()->toIso8601ZuluString('microsecond');
=======
final class InvoiceIssued extends BillingEvent
{
    public function __construct(
        string $organizationId,
        string $correlationId,
        public readonly string $invoiceId,
        public readonly string $invoiceNumber,
        public readonly string $customerId,
        public readonly ?string $orderId,
        public readonly int $totalAmount,
        public readonly string $currency,
        public readonly string $issueDate,
        public readonly string $dueDate,
    ) {
        parent::__construct($organizationId, $correlationId);
    }

    public function name(): string
    {
        return 'billing.invoice.issued';
    }

    /** @return array<string, mixed> */
    protected function payload(): array
    {
        return [
            'invoiceId' => $this->invoiceId,
            'invoiceNumber' => $this->invoiceNumber,
            'customerId' => $this->customerId,
            'orderId' => $this->orderId,
            'totalAmount' => $this->totalAmount,
            'currency' => $this->currency,
            'issueDate' => $this->issueDate,
            'dueDate' => $this->dueDate,
        ];
>>>>>>> 5b4d59a1336b11dae321c67a2854f5cb608df896
    }
}
