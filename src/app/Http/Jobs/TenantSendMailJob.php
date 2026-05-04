<?php

namespace App\Http\Jobs;

use App\Http\Jobs\System\TenantBaseJob;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Queued, tenant-aware email sender.
 * - Accepts a fully-prepared Mailable (attachments, etc.).
 * - Runs after DB commit, on the "mail" queue by default.
 * - Supports to/cc/bcc/replyTo/locale/mailer override.
 */
class TenantSendMailJob extends TenantBaseJob
{
    /** Predictable retry/backoff; worker flags still take precedence */
    public int $tries = 5;

    /** Linear/exponential backoff sequence (seconds) */
    public array $backoff = [10, 60, 300, 900];

    /** @var string|string[] */
    protected string|array $to;

    /** @var string[] */
    protected array $cc;

    /** @var string[] */
    protected array $bcc;

    /** @var array{address:string,name?:string}|null */
    protected ?array $replyTo;

    protected ?string $locale;

    protected ?string $mailer;

    protected Mailable $mailable;

    /**
     * @param  string  $tenant  Tenant key/slug
     * @param  string|string[]  $to  Single email or array of emails
     * @param  Mailable  $mailable  Already configured Mailable (attachments ok)
     * @param  string[]  $cc
     * @param  string[]  $bcc
     * @param  array{address:string,name?:string}|null  $replyTo
     * @param  string|null  $locale  e.g. 'ja', 'en'
     * @param  string|null  $mailer  mailer name from config/mail.php (e.g., 'smtp')
     */
    public function __construct(
        string $tenant,
        string|array $to,
        Mailable $mailable,
        array $cc = [],
        array $bcc = [],
        ?array $replyTo = null,
        ?string $locale = null,
        ?string $mailer = null,
        ?int $tenantId = null,
        ?string $schema = null,
    ) {
        parent::__construct($tenant, $tenantId, $schema);

        $this->to = $to;
        $this->mailable = $mailable;
        $this->cc = $cc;
        $this->bcc = $bcc;
        $this->replyTo = $replyTo;
        $this->locale = $locale;
        $this->mailer = $mailer;

        // Queue tuning
        $this->onQueue('default');
        $this->afterCommit(); // ensure DB state exists before sending
    }

    /**
     * Send email; exceptions bubble to TenantBaseJob for retry/fail.
     */
    protected function run(): void
    {
        // Apply locale if provided
        if ($this->locale) {
            $this->mailable->locale($this->locale);
        }

        // Apply replyTo directly on the Mailable
        if ($this->replyTo && ! empty($this->replyTo['address'])) {
            $this->mailable->replyTo($this->replyTo['address'], $this->replyTo['name'] ?? null);
        }

        // Begin a fluent Mail send chain; use specific mailer if set
        $chain = $this->mailer ? Mail::mailer($this->mailer)->to($this->to) : Mail::to($this->to);

        if (! empty($this->cc)) {
            $chain->cc($this->cc);
        }
        if (! empty($this->bcc)) {
            $chain->bcc($this->bcc);
        }

        // Send the mail
        $chain->send($this->mailable);

        Log::info('TenantSendMailJob sent email', [
            'tenant' => $this->tenant,
            'to' => $this->to,
            'cc' => $this->cc,
            'bcc' => $this->bcc,
            'locale' => $this->locale,
            'mailer' => $this->mailer,
            'time' => now()->toDateTimeString(),
            'mailable' => get_class($this->mailable),
        ]);
    }
}
