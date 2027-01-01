<?php

namespace App\Services\Otp;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\OtpVerification;
use App\Models\Scopes\CompanyScope;
use App\Models\WhatsAppPhoneNumber;
use App\Services\Billing\BillingService;
use App\Services\Messaging\OutboundMessageService;
use App\Services\Messaging\TemplateComponentBuilder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Generate a one-time password, store only its hash and deliver it
 * through an approved WhatsApp authentication template.
 */
class GenerateOtpService
{
    /** Maximum codes per phone number within RESEND_WINDOW_MINUTES. */
    public const MAX_PER_WINDOW = 5;

    public const RESEND_WINDOW_MINUTES = 10;

    public function __construct(
        protected OutboundMessageService $outbound,
        protected TemplateComponentBuilder $builder,
    ) {}

    /**
     * @return array{verification: OtpVerification, message: Message|null, plain_code?: string}
     */
    public function handle(
        Company $company,
        string $phone,
        int $length = 6,
        int $expiryMinutes = 5,
        ?Contact $contact = null,
        ?WhatsAppPhoneNumber $phoneNumber = null,
        ?string $templateName = null,
        array $templateVariables = [],
        bool $exposePlainCode = false,
        ?string $language = null,
        bool $deliver = true,
    ): array {
        if ($deliver) {
            app(BillingService::class)->ensureCanSend($company);
        }

        $contact ??= $this->outbound->contactFor($company, $phone);
        $phone = $contact->phone;

        $recent = OtpVerification::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $company->id)
            ->where('phone', $phone)
            ->where('created_at', '>=', now()->subMinutes(self::RESEND_WINDOW_MINUTES))
            ->count();

        if ($recent >= self::MAX_PER_WINDOW) {
            throw new OtpThrottledException('Too many codes requested for this number. Try again in a few minutes.');
        }

        $sender = $deliver ? ($phoneNumber ?? $this->outbound->resolveSender($company)) : $phoneNumber;
        $template = $deliver ? $this->resolveTemplate($company, $templateName, $language, $sender) : null;

        $code = $this->generateCode($length);

        // A new code replaces any pending code for the same number.
        OtpVerification::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $company->id)
            ->where('phone', $phone)
            ->where('status', 'pending')
            ->update(['status' => 'cancelled', 'cancelled_at' => now()]);

        $verification = OtpVerification::create([
            'company_id' => $company->id,
            'contact_id' => $contact->id,
            'whatsapp_phone_number_id' => $sender?->id,
            'reference' => OtpVerification::generateReference(),
            'phone' => $phone,
            'code_hash' => Hash::make($code),
            'status' => 'pending',
            'attempts' => 0,
            'max_attempts' => 5,
            'expires_at' => now()->addMinutes($expiryMinutes),
            'metadata' => [
                'length' => $length,
                'template' => $template?->name,
            ],
        ]);

        $message = null;

        if ($deliver) {
            $components = $template->isAuthentication()
                ? $this->builder->forOtp($template, $code)
                : $this->builder->build($template, $templateVariables ? array_map(
                    fn ($v) => str_replace('{{code}}', $code, (string) $v),
                    $templateVariables
                ) : [$code]);

            $message = $this->outbound->queue($company, $sender, $contact, [
                'type' => 'template',
                'message_template_id' => $template->id,
                'body' => str_replace('{{1}}', '******', $template->bodyText() ?: 'Verification code'),
                'metadata' => [
                    'otp_reference' => $verification->reference,
                    'template_components' => $components,
                ],
            ], sendNow: true);

            $verification->update(['message_id' => $message->id]);

            if ($message->status === 'failed') {
                $verification->update(['status' => 'failed']);

                throw new OtpDeliveryException($message->error_message ?: 'WhatsApp could not deliver the code.');
            }
        }

        $result = ['verification' => $verification->fresh(), 'message' => $message];

        if ($exposePlainCode) {
            $result['plain_code'] = $code;
        }

        return $result;
    }

    /**
     * The named template, or the company's approved authentication template.
     */
    protected function resolveTemplate(Company $company, ?string $name, ?string $language, ?WhatsAppPhoneNumber $sender = null): MessageTemplate
    {
        $query = MessageTemplate::withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $company->id)
            ->where('status', 'approved');

        if ($name) {
            $query->where('name', $name);
        } else {
            $query->where('category', 'authentication');
        }

        if ($language) {
            $query->orderByRaw('case when language = ? then 0 else 1 end', [$language]);
        }

        $candidates = $query->orderBy('id')->get();
        // Templates are approved per business account: it must be approved
        // on the account of the number the code goes from.
        $template = $sender
            ? $candidates->first(fn (MessageTemplate $t) => $t->statusFor($sender) === 'approved')
            : $candidates->first();

        if (! $template && $candidates->isNotEmpty()) {
            throw new RuntimeException(($name ? "Template \"{$name}\"" : 'Your authentication template')
                ." is approved on another WhatsApp Business Account, not the one {$sender?->phone_number} belongs to. Submit it for this number or send from a number on the account where it is approved.");
        }

        if (! $template) {
            throw new RuntimeException($name
                ? "Template \"{$name}\" was not found or is not approved."
                : 'No approved authentication template. Create one (category: Authentication) under Message Templates and submit it to Meta.');
        }

        return $template;
    }

    protected function generateCode(int $length): string
    {
        $code = '';

        for ($i = 0; $i < $length; $i++) {
            $code .= random_int(0, 9);
        }

        return $code;
    }
}
