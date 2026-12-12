<?php

namespace App\Notifications\Account;

use App\Notifications\PmmMailNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Informational account and security emails (mandatory; users cannot switch them off, A1-09). Queued:
 * they carry no code, token or link that grants anything, and saving never waits for them (N-3).
 */
class SecurityNotice extends PmmMailNotification implements ShouldQueue
{
    use Queueable;

    private const COPY = [
        'password_changed' => ['Your password was changed', ['The password for your account was just changed and your other devices were signed out.', 'If this was not you, use "Forgot password" on the sign-in page straight away.']],
        'password_reset' => ['Your password was reset', ['Your password was reset using an emailed link and every device was signed out.', 'If this was not you, reset your password again and contact your administrator.']],
        'two_factor_enabled' => ['Two-step verification is on', ['From now on, signing in also needs a code sent to this email address.']],
        'two_factor_disabled' => ['Two-step verification was turned off', ['Signing in no longer asks for an emailed code.', 'If this was not you, change your password and turn it back on.']],
        'two_factor_reset' => ['Your two-step verification was reset', ['The Super Admin reset two-step verification on your account and signed out your devices.', 'You will set it up again with an emailed code the next time you sign in.']],
        'new_device' => ['New sign-in to your account', ['Your account was just used to sign in from a device we have not seen before.', 'If this was you, no action is needed. If not, change your password and sign out all devices from Password and security.']],
        'sessions_revoked' => ['You were signed out of all devices', ['Every active session on your account was ended. Sign in again to continue.']],
        'account_deactivated' => ['Your account was deactivated', ['Your account can no longer be used to sign in. Your data is kept. Contact your administrator if you think this is a mistake.']],
        'account_reactivated' => ['Your account was reactivated', ['You can sign in to your account again.']],
        'email_changed' => ['Your sign-in email was changed', ['The sign-in email for your account was changed to :masked.', 'If you did not make this change, contact your administrator.']],
        'mobile_changed' => ['Your mobile number was changed', ['The mobile number on your account was changed to :masked.']],
        'contact_email_changed' => ['Your sign-in email was changed by an administrator', ['An administrator changed the sign-in email of your account on :when. The new address is :masked.', 'This is for your information only; no action is needed. Contact your administrator if you have questions.']],
        'contact_mobile_changed' => ['Your mobile number was changed by an administrator', ['An administrator changed the mobile number on your account on :when. The new number is :masked.', 'This is for your information only; no action is needed.']],
    ];

    /**
     * @param  string  $kind  one of the keys of COPY
     */
    public function __construct(private readonly string $kind, private readonly ?string $masked = null, private readonly ?string $when = null, string $recipientRole = 'account_address', ?string $subjectUserId = null)
    {
        parent::__construct();
        if (! isset(self::COPY[$kind])) {
            throw new \InvalidArgumentException("Unknown security notice {$kind}.");
        }
        $this->recipientRole = $recipientRole;
        $this->subjectUserId = $subjectUserId;
        $this->afterCommit();
    }

    public function dispatchType(): string
    {
        return $this->kind;
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$subject, $lines] = self::COPY[$this->kind];
        $message = (new MailMessage)->subject($subject);
        foreach ($lines as $line) {
            $message->line(strtr($line, [':masked' => (string) $this->masked, ':when' => (string) $this->when]));
        }

        return $message;
    }
}
