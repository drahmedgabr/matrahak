<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomerResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $token)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $baseUrl = rtrim((string) env('FRONTEND_URL', config('app.url')), '/');
        $url = $baseUrl.'/account?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);

        return (new MailMessage)
            ->subject('استعادة كلمة مرور حساب مطرحك')
            ->greeting('أهلًا بيكي في مطرحك')
            ->line('وصلنا طلب لتغيير كلمة المرور الخاصة بحسابك.')
            ->action('تغيير كلمة المرور', $url)
            ->line('الرابط صالح لمدة 60 دقيقة، ويمكن استخدامه مرة واحدة.')
            ->line('لو ما طلبتيش تغيير كلمة المرور، تجاهلي الرسالة دي.');
    }
}
