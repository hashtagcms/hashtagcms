<?php

namespace HashtagCms\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;

/** Laravel's reset e-mail, with the link to the admin's own reset page ({admin}/password/reset/{token}). */
class AdminResetPassword extends ResetPassword
{
    protected function resetUrl($notifiable)
    {
        $base = rtrim('/' . trim((string) htcms_admin_config('base_path'), '/'), '/');

        return url($base . '/password/reset/' . rawurlencode($this->token))
            . '?email=' . rawurlencode($notifiable->getEmailForPasswordReset());
    }
}
