<?php

namespace App\Mail;

use App\Enums\DISK;
use App\Http\Traits\DBTraits;
use App\Models\Tenant\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Class InfoMail
 *
 * Sends a dynamic tenant-aware email with optional attachments, embedded logo, and button array.
 */
class InfoMail extends Mailable
{
    use DBTraits;

    /** @var string Mail body content */
    public $content;

    /** @var string Mail subject */
    public $subject;

    /** @var string|Address Sender's email address */
    public $sender;

    /** @var array Additional metadata for headers/envelope */
    public $meta_data;

    /** @var array Attachments for the mail */
    public $attachment;

    /** @var array<int, array{label:string,url:string,style?:string,target?:string}> */
    public array $buttons = [];

    /** @var Tenant|\App\Models\Base\Tenant Tenant model for schema context */
    public $tenant;

    /**
     * @param  Model  $tenant
     * @param  string  $subject
     * @param  string  $content
     * @param  string|Address  $sender
     * @param  array  $meta_data
     * @param  array  $attachment
     * @param  array<int, array{label?:string,text?:string,url?:string,href?:string,style?:'primary'|'secondary'|'danger'|'ghost',target?:string}>  $buttons
     */
    public function __construct(
        string $tenant,
        $subject,
        $content,
        $sender,
        $meta_data = [],
        $attachment = [],
        array $buttons = [],
    ) {
        $tenant = Tenant::where('database', '=', $tenant)->where('del_flag', '=', Tenant::STATUS_ACTIVE)->first();
        $this->tenant = $tenant;
        $this->content = mb_convert_encoding($content, 'UTF-8', 'UTF-8');
        $this->subject = $subject;
        $this->sender = $sender;
        $this->meta_data = is_array($meta_data) ? $meta_data : [];
        $this->attachment = is_array($attachment) ? $attachment : [];
        $this->buttons = $this->normalizeButtons($buttons);
    }

    public function envelope(): Envelope
    {
        $sender = $this->resolveSender(); // from earlier fix; always returns Address

        // Only strings in metadata; stringify others
        $metadata = $this->metadataForEnvelope($this->meta_data);

        // Only set replyTo when explicitly provided
        $replyTo = $this->sender ? [$sender] : [];

        return new Envelope(
            from: $sender,
            replyTo: $replyTo,
            metadata: $metadata, // ✅ strings only
            subject: $this->subject,
        );
    }

    /**
     * Convert metadata values to strings (required by Symfony MetadataHeader).
     * - Scalars/Stringable → cast to string
     * - Arrays/objects → JSON-encode (with length cap to avoid giant headers)
     */
    protected function metadataForEnvelope(array $meta): array
    {
        $out = [];
        foreach ($meta as $k => $v) {
            if (is_scalar($v) || $v instanceof Stringable) {
                $out[$k] = (string) $v;
            } else {
                // JSON encode nested structures (unicode-friendly), cap length
                $json = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                // Keep headers small; many MTAs limit header size
                $out[$k] = Str::limit($json ?: '[]', 1000, '…');
            }
        }

        return $out;
    }

    /** Always return a valid Address (fallback to mail.from) */
    protected function resolveSender(): Address
    {
        if ($this->sender instanceof Address) {
            return $this->sender;
        }
        if (is_string($this->sender) && $this->sender !== '') {
            return new Address($this->sender);
        }
        // Fallback to config
        $from = (string) config('mail.from.address', 'no-reply@example.com');
        $name = (string) config('mail.from.name', config('app.name', 'Laravel'));

        return new Address($from, $name);
    }

    public function content(): Content
    {
        if (isset($this->tenant->database) && $this->tenant->database) {
            $this->changeDB($this->tenant->database);

            $disk = Storage::disk(DISK::LOG->value);
            $logDirectory = "{$this->tenant->database}/logs";

            if (! $disk->exists($logDirectory)) {
                $disk->makeDirectory($logDirectory);
            }

            $logPath = $disk->path("{$logDirectory}/laravel.log");
            config([
                'logging.channels.tenant' => [
                    'driver' => 'daily',
                    'path' => $logPath,
                    'level' => 'debug',
                    'days' => 14,
                ],
            ]);
        }

        $schema = DB::selectOne('SELECT current_schema() AS schema')->schema;
        log_message('Mail rendered in tenant schema: '.$schema);

        $logoBase64 = null;
        try {
            $logoPath = $this->tenant->logo ?? null;
            Log::info('LOGO: '.$logoPath);
            if ($logoPath && Storage::disk(DISK::BACKEND->value)->exists($logoPath)) {
                $file = Storage::disk(DISK::BACKEND->value)->get($logoPath);
                $ext = pathinfo($logoPath, PATHINFO_EXTENSION);
                $mime = match (strtolower($ext)) {
                    'jpg', 'jpeg' => 'image/jpeg',
                    'png' => 'image/png',
                    'gif' => 'image/gif',
                    default => 'application/octet-stream',
                };
                $logoBase64 = 'data:'.$mime.';base64,'.base64_encode($file);
            } else {
                Log::warning('Logo file not found: '.$logoPath);
            }
        } catch (Throwable $e) {
            Log::error('Failed to load logo: '.$e->getMessage());
        }

        return new Content(
            view: 'tenant.mail.info',
            with: [
                'content' => $this->content,
                'tenant' => $this->tenant,
                'logoBase64' => $logoBase64,
                'meta_data' => $this->meta_data,
                'buttons' => $this->buttons, // ← pass to view
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $attachments = [];
        $mimeTypes = [
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'txt' => 'text/plain',
            'csv' => 'text/csv',
            'zip' => 'application/zip',
        ];

        if (! empty($this->attachment)) {
            foreach ($this->attachment as $attachment) {
                if (! isset($attachment['file_path'], $attachment['ext'])) {
                    Log::error('Attachment file_path or extension is missing.');

                    continue;
                }

                if (! Storage::disk(DISK::BACKEND->toString())->exists($attachment['file_path'])) {
                    Log::error('Attachment file not found: '.$attachment['file_path']);

                    continue;
                }

                $ext = strtolower($attachment['ext']);
                $mime = $mimeTypes[$ext] ?? 'application/octet-stream';

                $attachments[] = Attachment::fromStorageDisk(DISK::BACKEND->toString(), $attachment['file_path'])
                    ->as(($attachment['file_name'] ?? 'file').'.'.$ext)
                    ->withMime($mime);
            }
        }

        return $attachments;
    }

    public function headers(): Headers
    {
        return new Headers(references: $this->meta_data['references'] ?? [], text: ['X-Mailer' => 'PHP/'.phpversion()]);
    }

    /**
     * Normalize incoming button array (accepts label/text + url/href aliases).
     *
     * @param  array<int, array{label?:mixed,text?:mixed,url?:mixed,href?:mixed,style?:mixed,target?:mixed}>  $buttons
     * @return array<int, array{label:string,url:string,style:string,target:string}>
     */
    protected function normalizeButtons(array $buttons): array
    {
        $out = [];
        foreach ($buttons as $b) {
            $label = trim((string) ($b['label'] ?? ($b['text'] ?? '')));
            $url = trim((string) ($b['url'] ?? ($b['href'] ?? '')));

            if ($label === '' || $url === '') {
                continue;
            }

            // Make relative URLs absolute (helps some mail clients)
            if (! preg_match('~^https?://~i', $url)) {
                try {
                    $url = url($url);
                } catch (Throwable) {
                }
            }

            $style = strtolower((string) ($b['style'] ?? 'primary'));
            $target = (string) ($b['target'] ?? '_blank');

            if (! in_array($style, ['primary', 'secondary', 'danger', 'ghost'], true)) {
                $style = 'primary';
            }

            $out[] = [
                'label' => mb_convert_encoding($label, 'UTF-8', 'UTF-8'),
                'url' => $url,
                'style' => $target === '' ? 'primary' : $style,
                'target' => $target === '' ? '_blank' : $target,
            ];
        }

        return $out;
    }
}
