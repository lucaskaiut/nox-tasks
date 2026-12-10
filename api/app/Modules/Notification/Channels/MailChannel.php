<?php

namespace App\Modules\Notification\Channels;

use App\Modules\Notification\Contracts\NotificationChannel;
use App\Modules\Notification\DTOs\NotificationMessage;
use App\Modules\Notification\Mail\NotificationMail;
use App\Modules\User\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * E-mail via mailer padrão da aplicação (config/mail.php).
 * Roda em fila: o envio SMTP nunca atrasa a requisição do usuário.
 */
class MailChannel implements NotificationChannel
{
    public function shouldSend(User $recipient, NotificationMessage $message): bool
    {
        if (filter_var($recipient->email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        $email = strtolower($recipient->email);
        $excludedPatterns = array_map(
            static fn (string $pattern): string => strtolower($pattern),
            (array) config('notifications.channels.mail.excluded_email_patterns', []),
        );

        if ($excludedPatterns !== [] && Str::is($excludedPatterns, $email)) {
            return false;
        }

        $excludedRoles = (array) config('notifications.channels.mail.excluded_roles', []);

        foreach ($excludedRoles as $role) {
            if (is_string($role) && $role !== '' && $recipient->hasRole($role)) {
                return false;
            }
        }

        return true;
    }

    public function send(User $recipient, NotificationMessage $message): void
    {
        Mail::to($recipient->email, $recipient->name)->send(new NotificationMail($message, $recipient->name));
    }
}
