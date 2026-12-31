<?php

declare(strict_types=1);

namespace app\modules\v1\auth\controllers;

use app\core\exceptions\ValidationException;
use app\core\rest\Controller;
use app\domain\users\exceptions\EmailNotConfirmedException;
use app\domain\users\models\User;
use app\domain\users\services\UserServiceInterface;
use app\domain\workspaces\services\GuestServiceInterface;
use app\modules\v1\auth\requests\ChangePasswordRequest;
use app\modules\v1\auth\requests\EmailRequest;
use app\modules\v1\auth\requests\LoginRequest;
use app\modules\v1\auth\requests\RegisterRequest;
use app\modules\v1\auth\requests\ResetPasswordRequest;
use app\modules\v1\auth\requests\TokenRequest;
use Override;
use Random\RandomException;
use Yii;
use yii\base\Module;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\TooManyRequestsHttpException;
use yii\web\UnauthorizedHttpException;

/**
 * Sign-up, sign-in and the password flows. UserService does the work; this controller reads
 * the request and writes the response.
 *
 * Signing in returns an access token (`{access_token, token_type, expires_in}`), the only token
 * there is (ADR 011); `refresh` trades a still-valid one for a new one. Signing out is the
 * client forgetting its token.
 */
final class AuthController extends Controller
{
    #[Override]
    public array $noAuthActions = [
        'register', 'confirm-email', 'resend-confirmation', 'login', 'forgot-password', 'reset-password', 'guest',
    ];

    /** Guest sign-ins one address may make in GUEST_WINDOW seconds. */
    public const int GUEST_SIGN_INS = 5;
    public const int GUEST_WINDOW = 3600;

    public function __construct(
        string $id,
        Module $module,
        private readonly UserServiceInterface $userService,
        private readonly GuestServiceInterface $guestService,
        array $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    /**
     * @throws ValidationException
     */
    public function actionRegister(): void
    {
        $request = $this->validate(new RegisterRequest(), Yii::$app->request->bodyParams);
        $this->userService->register((string) $request->name, (string) $request->email, (string) $request->password);
        // 202: the account exists but isn't usable until the emailed link is followed.
        Yii::$app->response->setStatusCode(202);
    }

    /**
     * @throws ValidationException
     * @throws BadRequestHttpException
     */
    public function actionConfirmEmail(): void
    {
        $request = $this->validate(new TokenRequest(), Yii::$app->request->bodyParams);
        $this->userService->confirmEmail((string) $request->token);
        Yii::$app->response->setStatusCode(204);
    }

    /**
     * @throws ValidationException
     */
    public function actionResendConfirmation(): void
    {
        $request = $this->validate(new EmailRequest(), Yii::$app->request->bodyParams);
        $this->userService->resendConfirmation((string) $request->email);
        Yii::$app->response->setStatusCode(202);
    }

    /**
     * @return array<string, mixed>
     * @throws RandomException
     * @throws UnauthorizedHttpException
     * @throws ValidationException
     * @throws EmailNotConfirmedException
     * @throws ForbiddenHttpException
     */
    public function actionLogin(): array
    {
        $request = $this->validate(new LoginRequest(), Yii::$app->request->bodyParams);

        return $this->userService->generateAccessToken($this->userService->authenticate((string) $request->email, (string) $request->password));
    }

    /**
     * Signs in as a new guest (ADR 021): a workspace of their own with demo data, as a Manager,
     * for GuestServiceInterface::GUEST_HOURS. Limited per client address, and in total.
     *
     * @return array<string, mixed>
     *
     * @throws RandomException
     * @throws TooManyRequestsHttpException
     */
    public function actionGuest(): array
    {
        $cache = Yii::$app->cache;
        $key = ['guest-sign-in', Yii::$app->request->getUserIP()];
        $used = $cache->get($key);
        $used = is_int($used) ? $used : 0;
        if ($used >= self::GUEST_SIGN_INS) {
            throw new TooManyRequestsHttpException(Yii::t('app/error', 'Too many guest sign-ins from this address. Try again in an hour.'));
        }
        $cache->set($key, $used + 1, self::GUEST_WINDOW);

        return $this->userService->generateAccessToken($this->guestService->createGuest());
    }

    /**
     * A new access token for the signed-in user, while their current one is still valid.
     *
     * @return array<string, mixed>
     * @throws RandomException
     */
    public function actionRefresh(): array
    {
        /** @var User $user the authenticator let only a signed-in user through */
        $user = Yii::$app->user->identity;

        return $this->userService->generateAccessToken($user);
    }

    /**
     * @throws ValidationException
     */
    public function actionForgotPassword(): void
    {
        $request = $this->validate(new EmailRequest(), Yii::$app->request->bodyParams);
        $this->userService->requestPasswordReset((string) $request->email);
        Yii::$app->response->setStatusCode(202);
    }

    /**
     * @throws ValidationException
     * @throws BadRequestHttpException
     */
    public function actionResetPassword(): void
    {
        $request = $this->validate(new ResetPasswordRequest(), Yii::$app->request->bodyParams);
        $this->userService->resetPassword((string) $request->token, (string) $request->password);
        Yii::$app->response->setStatusCode(204);
    }

    /**
     * Changes the password; the token this client holds keeps working (ADR 011).
     *
     * @throws UnauthorizedHttpException
     * @throws ValidationException
     */
    public function actionChangePassword(): void
    {
        $request = $this->validate(new ChangePasswordRequest(), Yii::$app->request->bodyParams);
        /** @var User $user the authenticator let only a signed-in user through */
        $user = Yii::$app->user->identity;
        $this->userService->changePassword($user, (string) $request->current_password, (string) $request->password);
        Yii::$app->response->setStatusCode(204);
    }

    /**
     * @return array<string, list<string>>
     */
    protected function verbs(): array
    {
        return [
            ...parent::verbs(),
            'register' => ['POST'],
            'confirm-email' => ['POST'],
            'resend-confirmation' => ['POST'],
            'login' => ['POST'],
            'forgot-password' => ['POST'],
            'reset-password' => ['POST'],
            'refresh' => ['POST'],
            'change-password' => ['POST'],
        ];
    }
}
