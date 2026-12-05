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
 *   A caller with the internal key (a frontend in api mode) gets the token back as "token" instead and sends the
 *   e-mail itself, so the link points at that frontend. 422 when no account uses the e-mail.
 * - POST public/user/v1/password/reset with email, token, password, password_confirmation. 422 with "status"
 *   (INVALID_USER, INVALID_TOKEN, EXPIRED) when the reset is refused.
 */
class PasswordController extends ApiBaseController
{
    public const NO_USER = "We can't find a user with that e-mail address.";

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
        if ($user === null) {
            return response()->json(['message' => self::NO_USER, 'errors' => ['email' => [self::NO_USER]]],
                Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (InternalKey::matches($request)) {
            return response()->json(['success' => true, 'message' => 'Reset token created.',
                'token' => $broker->createToken($user)], Response::HTTP_OK);
        }

        try {
            $status = $broker->sendResetLink($credentials);
        } catch (\Exception $exception) {
            logger()->error('Password reset e-mail not sent: ' . $exception->getMessage());

            return response()->json(['success' => false, 'message' => 'Password reset e-mail could not be sent.'],
                Response::HTTP_INTERNAL_SERVER_ERROR);
        }
        if ($status !== Password::RESET_LINK_SENT) {
            return response()->json(['success' => false, 'message' => trans($status)], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json(['success' => true, 'message' => trans($status)], Response::HTTP_OK);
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
                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return response()->json(['success' => true, 'message' => 'Your password has been reset!', 'status' => 'SUCCESS'],
                Response::HTTP_OK);
        }

        // Laravel's broker reports an expired token as an invalid one.
        [$code, $message] = $status === Password::INVALID_USER
            ? ['INVALID_USER', self::NO_USER]
            : ['INVALID_TOKEN', 'This password reset token is invalid.'];

        return response()->json(['success' => false, 'message' => $message, 'status' => $code],
            Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
