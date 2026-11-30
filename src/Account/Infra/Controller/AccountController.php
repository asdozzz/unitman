<?php

namespace App\Account\Infra\Controller;
use App\Account\Business\Command\ActivateAccountByAdmin;
use App\Account\Business\Command\BlockByAdmin;
use App\Account\Business\Command\ChangeEmailByAdmin;
use App\Account\Business\Command\ChangeMyLocale;
use App\Account\Business\Command\ChangeMyNickname;
use App\Account\Business\Command\ChangeMyPassword;
use App\Account\Business\Command\ChangeNicknameByAdmin;
use App\Account\Business\Command\ChangePasswordByAdmin;
use App\Account\Business\Command\ChangeRoleByAdmin;
use App\Account\Business\Command\ObnovitToken;
use App\Account\Business\Command\PoluchitSpisokVsehPolzovateleiDlyAdministrirovaniya;
use App\Account\Business\Command\RegisterAccount;
use App\Account\Business\Command\RegisterPendingAccount;
use App\Account\Business\Command\ResendEmailVerificationCode;
use App\Account\Business\Command\UnblockByAdmin;
use App\Account\Business\Command\VerifyEmail;
use App\Account\Business\UseCase\ActivateAccountByAdminUseCase;
use App\Account\Business\UseCase\BlockByAdminUseCase;
use App\Account\Business\UseCase\ChangeEmailByAdminUseCase;
use App\Account\Business\UseCase\ChangeMyLocaleUseCase;
use App\Account\Business\UseCase\ChangeMyNicknameUseCase;
use App\Account\Business\UseCase\ChangeMyPasswordUseCase;
use App\Account\Business\UseCase\ChangeNicknameByAdminUseCase;
use App\Account\Business\UseCase\ChangePasswordByAdminUseCase;
use App\Account\Business\UseCase\ChangeRoleByAdminUseCase;
use App\Account\Business\UseCase\ObnovitTokenUseCase;
use App\Account\Business\UseCase\OtzyvRefreshTokenUseCase;
use App\Account\Business\UseCase\PoluchitMoiStatusQuery;
use App\Account\Business\UseCase\PoluchitNastroikiAccountaUseCase;
use App\Account\Business\UseCase\PoluchitSpisokVsehPolzovateleiDlyAdministrirovaniyaQuery;
use App\Account\Business\UseCase\PoluchitSpisokVsehPolzovateleiQuery;
use App\Account\Business\UseCase\RegisterAccountUseCase;
use App\Account\Business\UseCase\RegisterPendingAccountUseCase;
use App\Account\Business\UseCase\ResendEmailVerificationCodeUseCase;
use App\Account\Business\UseCase\UnblockByAdminUseCase;
use App\Account\Business\UseCase\VerifyEmailUseCase;
use App\Account\Infra\Http\CookieAuthRequestGuard;
use App\Account\Infra\Http\RefreshTokenCookie;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/account')]
final class AccountController extends AbstractController
{
    #[OA\Post(
        path: '/api/account/register',
        summary: 'Регистрация аккаунта',
        description: 'Создаёт аккаунт администратором и отправляет временный пароль на email. '
            . 'Обязательные поля: email, roles (строка, например ROLE_USER) и locale (например ru). '
            . 'Если пользователь не указал роль или локаль — уточните их перед вызовом.',
        tags: ['Account'],
        x: [
            'ai-enabled' => true,
            'ai-roles' => ['ROLE_ADMIN'],
            'ai-confirm' => true,
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/RegisterAccount')
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Идентификатор созданного аккаунта',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/IdHolder'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 403, description: 'Недостаточно прав (security.access_denied)'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/register', methods: ['POST'])]
    function register(RegisterAccount $command, RegisterAccountUseCase $useCase): Response
    {
        $id = $useCase->handle($command);
        return $this->json(\App\Utils\Model\Reponse\Response::success(['id' => $id]));
    }

    #[OA\Post(
        path: '/api/account/changePasswordByAdmin',
        summary: 'Изменить пароль аккаунта (администратор)',
        tags: ['Account'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/ChangePasswordByAdmin')
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Пустой ответ: пароль изменён',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', type: 'null', description: 'Пустой ответ: пароль изменён'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/changePasswordByAdmin', methods: ['POST'])]
    function changePasswordByAdmin(ChangePasswordByAdmin $command, ChangePasswordByAdminUseCase $useCase): Response
    {
        $useCase->handle($command);
        return $this->json(\App\Utils\Model\Reponse\Response::successStub());
    }

    #[OA\Post(
        path: '/api/account/changeMyPassword',
        summary: 'Изменить свой пароль',
        tags: ['Account'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/ChangeMyPassword')
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Пустой ответ: свой пароль изменён',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', type: 'null', description: 'Пустой ответ: свой пароль изменён'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/changeMyPassword', methods: ['POST'])]
    function changeMyPassword(ChangeMyPassword $command, ChangeMyPasswordUseCase $useCase): Response
    {
        $useCase->handle($command);
        return $this->json(\App\Utils\Model\Reponse\Response::successStub());
    }

    #[OA\Post(
        path: '/api/account/changeNicknameByAdmin',
        summary: 'Изменить никнейм аккаунта (администратор)',
        tags: ['Account'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/ChangeNicknameByAdmin')
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Пустой ответ: никнейм изменён',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', type: 'null', description: 'Пустой ответ: никнейм изменён'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/changeNicknameByAdmin', methods: ['POST'])]
    function changeNicknameByAdmin(ChangeNicknameByAdmin $command, ChangeNicknameByAdminUseCase $useCase): Response
    {
        $useCase->handle($command);
        return $this->json(\App\Utils\Model\Reponse\Response::successStub());
    }

    #[OA\Post(
        path: '/api/account/changeRoleByAdmin',
        summary: 'Изменить роль аккаунта (администратор)',
        tags: ['Account'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/ChangeRoleByAdmin')
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Пустой ответ: роль изменена',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', type: 'null', description: 'Пустой ответ: роль изменена'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/changeRoleByAdmin', methods: ['POST'])]
    function changeRoleByAdmin(ChangeRoleByAdmin $command, ChangeRoleByAdminUseCase $useCase): Response
    {
        $useCase->handle($command);
        return $this->json(\App\Utils\Model\Reponse\Response::successStub());
    }

    #[OA\Post(
        path: '/api/account/changeMyNickname',
        summary: 'Изменить свой никнейм',
        tags: ['Account'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/ChangeMyNickname')
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Пустой ответ: свой никнейм изменён',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', type: 'null', description: 'Пустой ответ: свой никнейм изменён'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/changeMyNickname', methods: ['POST'])]
    function changeMyNickname(ChangeMyNickname $command, ChangeMyNicknameUseCase $useCase): Response
    {
        $useCase->handle($command);
        return $this->json(\App\Utils\Model\Reponse\Response::successStub());
    }

    #[OA\Post(
        path: '/api/account/changeEmailByAdmin',
        summary: 'Изменить email аккаунта (администратор)',
        tags: ['Account'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/ChangeEmailByAdmin')
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Пустой ответ: email изменён',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', type: 'null', description: 'Пустой ответ: email изменён'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/changeEmailByAdmin', methods: ['POST'])]
    function changeEmail(ChangeEmailByAdmin $command, ChangeEmailByAdminUseCase $useCase): Response
    {
        $useCase->handle($command);
        return $this->json(\App\Utils\Model\Reponse\Response::successStub());
    }

    #[OA\Post(
        path: '/api/account/blockByAdmin',
        summary: 'Заблокировать аккаунт (администратор)',
        tags: ['Account'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/BlockByAdmin')
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Пустой ответ: аккаунт заблокирован',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', type: 'null', description: 'Пустой ответ: аккаунт заблокирован'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/blockByAdmin', methods: ['POST'])]
    function block(BlockByAdmin $command, BlockByAdminUseCase $useCase): Response
    {
        $useCase->handle($command);
        return $this->json(\App\Utils\Model\Reponse\Response::successStub());
    }

    #[OA\Post(
        path: '/api/account/unblockByAdmin',
        summary: 'Разблокировать аккаунт (администратор)',
        tags: ['Account'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/UnblockByAdmin')
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Пустой ответ: аккаунт разблокирован',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', type: 'null', description: 'Пустой ответ: аккаунт разблокирован'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/unblockByAdmin', methods: ['POST'])]
    function unblock(UnblockByAdmin $command, UnblockByAdminUseCase $useCase): Response
    {
        $useCase->handle($command);
        return $this->json(\App\Utils\Model\Reponse\Response::successStub());
    }

    #[OA\Get(
        path: '/api/account/poluchitVsehPolzovatelei',
        summary: 'Список всех пользователей',
        tags: ['Account'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Список всех пользователей',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(
                            property: 'data',
                            description: 'Список всех пользователей',
                            type: 'array',
                            items: new OA\Items(ref: '#/components/schemas/AccountUser')
                        ),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/poluchitVsehPolzovatelei', methods: ['GET'])]
    function poluchitVsehPolzovatelei(PoluchitSpisokVsehPolzovateleiQuery $useCase): Response
    {
        $result = $useCase->handle();
        return $this->json(\App\Utils\Model\Reponse\Response::success($result));
    }

    #[OA\Post(
        path: '/api/account/poluchitVsehPolzovateleiDlyAdministrorovaniya',
        summary: 'Список всех пользователей для администрирования',
        tags: ['Account'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Список пользователей с данными для администрирования',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(
                            property: 'data',
                            description: 'Список пользователей с данными для администрирования',
                            type: 'array',
                            items: new OA\Items(ref: '#/components/schemas/ManagedAccount')
                        ),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/poluchitVsehPolzovateleiDlyAdministrorovaniya', methods: ['POST'])]
    function poluchitVsehPolzovateleiDlyAdministrorovaniya(#[MapRequestPayload] PoluchitSpisokVsehPolzovateleiDlyAdministrirovaniya $command, PoluchitSpisokVsehPolzovateleiDlyAdministrirovaniyaQuery $useCase): Response
    {
        $result = $useCase->handle($command);
        return $this->json(\App\Utils\Model\Reponse\Response::success($result));
    }

    #[OA\Post(
        path: '/api/account/changeMyLocale',
        summary: 'Изменить свою локаль',
        tags: ['Account'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/ChangeMyLocale')
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Пустой ответ: локаль изменена',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', type: 'null', description: 'Пустой ответ: локаль изменена'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/changeMyLocale', methods: ['POST'])]
    function changeMyLocale(ChangeMyLocale $command, ChangeMyLocaleUseCase $useCase): Response
    {
        $useCase->handle($command);
        return $this->json(\App\Utils\Model\Reponse\Response::successStub());
    }

    #[OA\Post(
        path: '/api/account/refreshToken',
        summary: 'Обновить access-токен по HttpOnly refresh-cookie',
        tags: ['Account'],
        description: 'Публичный эндпоинт. Refresh-токен читается из HttpOnly cookie, ротируется и возвращается только обновлённой cookie. Requires Origin allowlist + X-Requested-With.',
        security: [],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Новый access-токен в теле; новый refresh-токен — в HttpOnly cookie',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(
                            property: 'data',
                            required: ['token'],
                            properties: [
                                new OA\Property(property: 'token', type: 'string', example: 'eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9...'),
                            ],
                            type: 'object'
                        ),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 401, description: 'Cookie отсутствует, просрочена или отозвана'),
            new OA\Response(response: 403, description: 'CSRF-проверка Origin/X-Requested-With не пройдена'),
        ]
    )]
    #[Route('/refreshToken', methods: ['POST'])]
    function refreshToken(
        Request $request,
        CookieAuthRequestGuard $guard,
        RefreshTokenCookie $refreshTokenCookie,
        ObnovitTokenUseCase $useCase,
    ): Response {
        $guard->assertAllowed($request);

        $refreshToken = $request->cookies->get(RefreshTokenCookie::NAME);
        $refreshToken = is_string($refreshToken) ? $refreshToken : '';

        if ($refreshToken === '') {
            $response = $this->json(
                \App\Utils\Model\Reponse\Response::fail(['message' => 'account.refresh_token.missing']),
                Response::HTTP_UNAUTHORIZED,
            );
            $response->headers->setCookie($refreshTokenCookie->clear());

            return $response;
        }

        try {
            $result = $useCase->handle(new ObnovitToken($refreshToken));
        } catch (\DomainException) {
            // Не раскрываем причину (not_found/expired/revoked) и не логируем cookie.
            $response = $this->json(
                \App\Utils\Model\Reponse\Response::fail(['message' => 'account.refresh_token.invalid']),
                Response::HTTP_UNAUTHORIZED,
            );
            $response->headers->setCookie($refreshTokenCookie->clear());

            return $response;
        }

        $response = $this->json(\App\Utils\Model\Reponse\Response::success([
            'token' => $result->token,
        ]));
        $response->headers->setCookie($refreshTokenCookie->create($result->refreshToken));

        return $response;
    }

    #[OA\Post(
        path: '/api/account/logout',
        summary: 'Завершить сессию: отозвать refresh-токен и очистить cookie',
        tags: ['Account'],
        description: 'Публичный эндпоинт. Требует Origin allowlist + X-Requested-With. Всегда очищает cookie.',
        security: [],
        responses: [
            new OA\Response(response: 200, description: 'Сессия завершена'),
            new OA\Response(response: 403, description: 'CSRF-проверка Origin/X-Requested-With не пройдена'),
        ]
    )]
    #[Route('/logout', methods: ['POST'])]
    function logout(
        Request $request,
        CookieAuthRequestGuard $guard,
        RefreshTokenCookie $refreshTokenCookie,
        OtzyvRefreshTokenUseCase $otzyvRefreshTokenUseCase,
    ): Response {
        $guard->assertAllowed($request);

        $refreshToken = $request->cookies->get(RefreshTokenCookie::NAME);
        $refreshToken = is_string($refreshToken) ? $refreshToken : '';

        // Отзыв best-effort: неизвестный/просроченный токен не мешает logout.
        $otzyvRefreshTokenUseCase->handle($refreshToken);

        $response = $this->json(\App\Utils\Model\Reponse\Response::successStub());
        $response->headers->setCookie($refreshTokenCookie->clear());

        return $response;
    }

    #[OA\Get(
        path: '/api/account/poluchitNastroikiPolzovatelya',
        summary: 'Настройки текущего пользователя',
        tags: ['Account'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Настройки текущего пользователя',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/AccountSettings'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/poluchitNastroikiPolzovatelya', methods: ['GET'])]
    function poluchitNastroikiPolzovatelya(PoluchitNastroikiAccountaUseCase $useCase): Response
    {
        return $this->json(\App\Utils\Model\Reponse\Response::success($useCase->handle()));
    }

    #[OA\Post(
        path: '/api/account/requestRegistration',
        summary: 'Публичная заявка на регистрацию',
        tags: ['Account'],
        description: 'Создаёт неподтверждённый аккаунт и отправляет код на email. Доступ откроется после подтверждения email и активации администратором.',
        security: [],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/RegisterPendingAccount')
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Идентификатор созданного аккаунта',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/IdHolder'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/requestRegistration', methods: ['POST'])]
    function requestRegistration(RegisterPendingAccount $command, RegisterPendingAccountUseCase $useCase): Response
    {
        $id = $useCase->handle($command);
        return $this->json(\App\Utils\Model\Reponse\Response::success(['id' => $id]));
    }

    #[OA\Post(
        path: '/api/account/verifyEmail',
        summary: 'Подтвердить email кодом из письма',
        tags: ['Account'],
        security: [],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/VerifyEmail')
        ),
        responses: [
            new OA\Response(response: 200, description: 'Email подтверждён'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/verifyEmail', methods: ['POST'])]
    function verifyEmail(VerifyEmail $command, VerifyEmailUseCase $useCase): Response
    {
        $useCase->handle($command);
        return $this->json(\App\Utils\Model\Reponse\Response::successStub());
    }

    #[OA\Post(
        path: '/api/account/resendEmailVerification',
        summary: 'Повторно отправить код подтверждения email',
        tags: ['Account'],
        security: [],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/ResendEmailVerification')
        ),
        responses: [
            new OA\Response(response: 200, description: 'Код отправлен, если аккаунт существует и не подтверждён'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/resendEmailVerification', methods: ['POST'])]
    function resendEmailVerification(ResendEmailVerificationCode $command, ResendEmailVerificationCodeUseCase $useCase): Response
    {
        $useCase->handle($command);
        return $this->json(\App\Utils\Model\Reponse\Response::successStub());
    }

    #[OA\Post(
        path: '/api/account/activateByAdmin',
        summary: 'Активировать аккаунт (администратор)',
        tags: ['Account'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/ActivateAccountByAdmin')
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Пустой ответ: аккаунт активирован',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', type: 'null', description: 'Пустой ответ: аккаунт активирован'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/activateByAdmin', methods: ['POST'])]
    function activateByAdmin(ActivateAccountByAdmin $command, ActivateAccountByAdminUseCase $useCase): Response
    {
        $useCase->handle($command);
        return $this->json(\App\Utils\Model\Reponse\Response::successStub());
    }

    #[OA\Get(
        path: '/api/account/myStatus',
        summary: 'Статус активации текущего пользователя',
        tags: ['Account'],
        description: 'Доступен неактивированному пользователю: по нему фронтенд понимает, что аккаунт уже активирован.',
        responses: [
            new OA\Response(
                response: 200,
                description: 'Статус активации и роли',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/AccountActivationStatus'),
                    ],
                    type: 'object'
                )
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 500, description: 'Ошибка обработки (FailEnvelope либо ErrorEnvelope)'),
        ]
    )]
    #[Route('/myStatus', methods: ['GET'])]
    function myStatus(PoluchitMoiStatusQuery $query): Response
    {
        return $this->json(\App\Utils\Model\Reponse\Response::success($query->handle()));
    }
}
