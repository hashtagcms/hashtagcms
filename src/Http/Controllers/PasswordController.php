<?php

namespace HashtagCms\Http\Controllers;

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use HashtagCms\Core\Utils\CacheKeys;

class PasswordController extends FrontendBaseController
{
    /**
     * The answer to a reset request, whether or not an account uses the e-mail, so the form does not tell a
     * stranger which e-mails are registered.
     */
    public const RESET_LINK_MAYBE_SENT = 'If that e-mail address is registered, we have e-mailed a password reset link.';

    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset requests
    | and uses a simple trait to include this behavior. You're free to
    | explore this trait and override any methods you wish to tweak.
    |
    */

    /**
     * Where to redirect users after resetting their password.
     *
     * @var string
     */
    protected $redirectTo = '/';

    /**
     * Get the post register / login redirect path.
     *
     * @return string
     */
    public function redirectPath()
    {
        if (method_exists($this, 'redirectTo')) {
            return $this->redirectTo();
        }

        return property_exists($this, 'redirectTo') ? $this->redirectTo : '/home';
    }

    /**
     * Send a reset link to the given user.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
     */
    public function sendResetLinkEmail(Request $request)
    {
        $this->validateEmail($request);

        // We will send the password reset link to this user. Once we have attempted
        // to send the link, we will examine the response then see the message we
        // need to show to the user. Finally, we'll send out a proper response.
        // Every outcome gets the same answer: a sent link, a missing account, a throttled one (Laravel throttles
        // only real accounts) and a mail failure (which only a real account can hit). Anything else would tell a
        // stranger which e-mails are registered. A failure is logged for the site owner, without the link.
        try {
            $response = $this->broker()->sendResetLink($this->credentials($request));
            if (!in_array($response, [Password::RESET_LINK_SENT, Password::INVALID_USER, Password::RESET_THROTTLED], true)) {
                logger()->error('Password reset link not sent: ' . $response);
            }
        } catch (\Throwable $exception) {
            logger()->error('Password reset e-mail not sent: ' . $exception->getMessage());
            $response = Password::RESET_LINK_SENT;
        }

        return $this->sendResetLinkResponse($request, $response);
    }

    /**
     * Validate the email for the given request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return void
     */
    protected function validateEmail(Request $request)
    {
        $request->validate(['email' => 'required|email']);
    }

    /**
     * Get the response for a successful password reset link.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  string  $response
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
     */
    protected function sendResetLinkResponse(Request $request, $response)
    {
        return back()->with('status', self::RESET_LINK_MAYBE_SENT);
    }

    /**
     * Get the response for a failed password reset link.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  string  $response
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
     */
    protected function sendResetLinkFailedResponse(Request $request, $response)
    {
        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => trans($response)]);
    }

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest');
    }

    /**
     * Hint: password.request | HashtagCms\Http\Controllers\Auth\ForgotPasswordController@showLinkRequestForm
     *
     * Render page (@override)
     *
     * @return array|\Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function index(Request $request)
    {

        return parent::index($request);

    }

    /**
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */

    //Hint: password.email   | HashtagCms\Http\Controllers\Auth\ForgotPasswordController@sendResetLinkEmail
    public function email(Request $request)
    {
        if ($request->method() == 'GET') {
            return $this->reset($request);
        }
        try {
            return $this->sendResetLinkEmail($request);

        } catch (\Exception $exception) {
            return redirect('/password/reset')
                ->with('errorMessage', trans($exception->getMessage()));
        }

    }

    /**
     * @param  null  $token
     * @return array
     *
     * * If no token is present, display the link request form.
     */

    //Hint: password.reset   | HashtagCms\Http\Controllers\Auth\ResetPasswordController@showResetForm
    public function reset(Request $request, $token = null)
    {

        if ($token != null) {
            $this->bindDataForView('auth/passwords/email', ['token' => $token, 'email' => $request->email]);
        }

        return parent::index($request);

    }

    /**
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */

    //Hint: password.update  | HashtagCms\Http\Controllers\Auth\ResetPasswordController@reset
    public function update(Request $request)
    {

        $validator = Validator::make($request->all(), $this->rules());

        // Redirects back with the errors and input, or answers 422 JSON to a JSON request.
        $validator->validate();

        // Here we will attempt to reset the user's password. If it is successful we
        // will update the password on an actual user model and persist it to the
        // database. Otherwise we will parse the error and return the response.
        $response = $this->broker()->reset(
            $this->credentials($request),
            function ($user, $password) {
                $this->resetPassword($user, $password);
            }
        );

        // If the password was successfully reset, we will redirect the user back to
        // the application's home authenticated view. If there is an error we can
        // redirect them back to where they came from with their error message.

        if ($response == Password::PASSWORD_RESET) {
            return $this->sendResetResponse($request, $response);
        }

        // An unknown e-mail gets the bad-token answer, so this form does not reveal registered e-mails either.
        return $this->sendResetFailedResponse($request,
            $response === Password::INVALID_USER ? Password::INVALID_TOKEN : $response);
    }

    /*** From ResetPassword Trait   ***/

    /**
     * Get the password reset validation rules.
     *
     * @return array
     */
    protected function rules()
    {
        return [
            'token' => 'required',
            'email' => 'required|email',
            'password' => 'required|confirmed|min:6',
        ];
    }

    /**
     * Get the password reset validation error messages.
     *
     * @return array
     */
    protected function validationErrorMessages()
    {
        return [];
    }

    /**
     * Get the password reset credentials from the request.
     *
     * @return array
     */
    protected function credentials(Request $request)
    {
        return $request->only(
            'email',
            'password',
            'password_confirmation',
            'token'
        );
    }

    /**
     * Reset the given user's password.
     *
     * @param  \Illuminate\Contracts\Auth\CanResetPassword  $user
     * @param  string  $password
     * @return void
     */
    protected function resetPassword($user, $password)
    {
        $user->password = Hash::make($password);

        $user->setRememberToken(Str::random(60));

        $user->save();

        // A new password ends the user's other sign-ins: their API tokens too.
        if (method_exists($user, 'tokens')) {
            $user->tokens()->delete();
        }

        event(new PasswordReset($user));

        $this->guard()->login($user);
    }

    /**
     * Get the response for a successful password reset.
     *
     * @param  string  $response
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
     */
    protected function sendResetResponse(Request $request, $response)
    {
        return redirect($this->redirectPath())
            ->with(CacheKeys::CMS_MESSAGE, trans($response));
    }

    /**
     * Get the response for a failed password reset.
     *
     * @param  string  $response
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
     */
    protected function sendResetFailedResponse(Request $request, $response)
    {
        return redirect()->back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => trans($response)]);
    }

    /**
     * Get the broker to be used during password reset.
     *
     * @return \Illuminate\Contracts\Auth\PasswordBroker
     */
    public function broker()
    {
        return Password::broker();
    }

    /**
     * Get the guard to be used during password reset.
     *
     * @return \Illuminate\Contracts\Auth\StatefulGuard
     */
    protected function guard()
    {
        return Auth::guard();
    }
}
