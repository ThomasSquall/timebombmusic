<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    public function __construct(public string $token)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = config('app.frontend_url') . '/reset-password?' . http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        $expire = (int) config('auth.passwords.' . config('auth.defaults.passwords') . '.expire', 60);

        return (new MailMessage())
            ->subject('Reimposta la tua password')
            ->greeting('Ciao' . ($notifiable->name ? ' ' . $notifiable->name : '') . ',')
            ->line('Abbiamo ricevuto una richiesta di reset della password per il tuo account.')
            ->action('Reimposta password', $url)
            ->line("Il link scade tra {$expire} minuti.")
            ->line('Se non hai richiesto tu il reset, puoi ignorare questa email: la tua password resterà invariata.')
            ->salutation('A presto, il team Timebomb Music');
    }
}
