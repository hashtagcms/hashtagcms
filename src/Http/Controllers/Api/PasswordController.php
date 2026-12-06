<?php

namespace HashtagCms\Http\Controllers\Api;

use HashtagCms\Core\Utils\InternalKey;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Password reset over the API, on Laravel's password broker (the same token table as the frontend's forms). The
 * Java edition has the same two endpoints and answers.
 *
 * - POST public/user/v1/password/forgot with email: e-mails the reset link (the frontend's password.reset route).
 *   The answer is the same 200 whether the e-mail is registered, unknown, throttled or the mail could not be sent.
 *   A caller with the internal key (a frontend in api mode) gets the token back as "token" instead and sends the
 *   e-mail itself, so the link points at that frontend; it alone is told (422) when no account uses the e-mail.
 *   Any other caller gets the same 200 answer whether or not the e-mail is registered, so the API does not reveal
 *   which e-mails have accounts.
 * - POST public/user/v1/password/reset with email, token, password, password_confirmation. 422 with "status"
 *   (INVALID_TOKEN, EXPIRED; INVALID_USER only for a caller with the internal key) when the reset is refused.
 */
class PasswordController extends ApiBaseController
{
    public const NO_USER = "We can't find a user with that e-mail address.";

    public const MAYBE_SENT = \HashtagCms\Http\Controllers\PasswordController::RESET_LINK_MAYBE_SENT;

    public function forgot(Request $request)
    {
        $validator = Validator::make($request->all(), ['email' => 'required|email']);
        if ($validator->fails()) {
            $errors = $validator->getMessageBag()->toArray();

            return response()->json(['message' => $validator->getMessageBag()->first(), 'errors' => $errors],
                Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $broker = Password::broker();
        $credentials = ['email' => $request->input('email')];
        $user = $broker->getUser($credentials);
        $internal = InternalKey::matches($request);
        if ($user === null) {
            if (!$internal) {
                return response()->json(['success' => true, 'message' => self::MAYBE_SENT], Response::HTTP_OK);
            }

            return response()->json(['message' => self::NO_USER, 'errors' => ['email' => [self::NO_USER]]],
                Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($internal) {
            return response()->json(['success' => true, 'message' => 'Reset token created.',
                'token' => $broker->createToken($user)], Response::HTTP_OK);
        }

        // Every outcome gets the same answer, a mail failure included (only a real account can hit one), so the
        // API does not reveal which e-mails have accounts. A failure is logged for the site owner, without the link.
        try {
            $status = $broker->sendResetLink($credentials);
            if ($status !== Password::RESET_LINK_SENT && $status !== Password::RESET_THROTTLED) {
                logger()->error('Password reset link not sent: ' . $status);
            }
        } catch (\Throwable $exception) {
            logger()->error('Password reset e-mail not sent: ' . $exception->getMessage());
        }

        return response()->json(['success' => true, 'message' => self::MAYBE_SENT], Response::HTTP_OK);
    }

    public function reset(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'token' => 'required',
            'email' => 'required|email',
            'password' => 'required|confirmed|min:6',
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->getMessageBag()->first(),
                'errors' => $validator->getMessageBag()->toArray()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $status = Password::broker()->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->password = Hash::make($password);
                $user->setRememberToken(Str::random(60));
                $user->save();
                // A new password ends the user's other sign-ins: their API tokens too.
                if (method_exists($user, 'tokens')) {
                    $user->tokens()->delete();
                }
                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return response()->json(['success' => true, 'message' => 'Your password has been reset!', 'status' => 'SUCCESS'],
                Response::HTTP_OK);
        }

        // Laravel's broker reports an expired token as an invalid one. Only a caller with the internal key is told
        // that no account uses the e-mail; anyone else gets the bad-token answer.
        [$code, $message] = $status === Password::INVALID_USER && InternalKey::matches($request)
            ? ['INVALID_USER', self::NO_USER]
            : ['INVALID_TOKEN', 'This password reset token is invalid.'];

        return response()->json(['success' => false, 'message' => $message, 'status' => $code],
            Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
