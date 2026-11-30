<?php

declare(strict_types=1);

namespace App\Settings\Infra\Controller;

use App\Settings\Business\Command\ProveritPochtu;
use App\Settings\Business\Command\SohranitNastroikiPochti;
use App\Settings\Business\Exception\NastroikiPochtiNevalidny;
use App\Settings\Business\UseCase\PoluchitNastroikiPochtiQuery;
use App\Settings\Business\UseCase\PoluchitStatusPochtyQuery;
use App\Settings\Business\UseCase\ProveritPochtuUseCase;
use App\Settings\Business\UseCase\SohranitNastroikiPochtiUseCase;
use App\Utils\Model\Reponse\Response;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Админские SMTP-настройки.
 *
 * Контракт маршрутов (утверждён отдельно от blueprint):
 *  - GET  /api/admin/mailSettings
 *  - POST /api/admin/mailSettings
 *  - POST /api/admin/mailSettings/test
 *  - GET  /api/admin/mailSettings/status
 *
 * Роль администратора проверяется в use case (defense in depth) и в
 * security.yaml. Ответы никогда не содержат `password`/`password_cipher`.
 */
#[Route('/api/admin/mailSettings')]
final class AdminMailSettingsController extends AbstractController
{
    #[OA\Get(
        path: '/api/admin/mailSettings',
        operationId: 'admin_mail_settings_get',
        summary: 'Текущие SMTP-настройки (администратор)',
        tags: ['Settings'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Настройки SMTP; пароль не раскрывается, только hasPassword',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/MailSettings'),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 403, description: 'Недостаточно прав (не администратор)'),
        ],
    )]
    #[Route('', methods: ['GET'])]
    public function get(PoluchitNastroikiPochtiQuery $query): JsonResponse
    {
        return $this->vypolnit(static fn (): array => $query->handle()->toArray());
    }

    #[OA\Post(
        path: '/api/admin/mailSettings',
        operationId: 'admin_mail_settings_save',
        summary: 'Сохранить SMTP-настройки (администратор)',
        tags: ['Settings'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['host', 'port', 'encryption', 'fromAddress'],
                properties: [
                    new OA\Property(property: 'enabled', type: 'boolean', default: true),
                    new OA\Property(property: 'host', type: 'string'),
                    new OA\Property(property: 'port', type: 'integer', default: 587),
                    new OA\Property(property: 'encryption', type: 'string', enum: ['none', 'tls', 'ssl']),
                    new OA\Property(property: 'username', type: 'string'),
                    new OA\Property(property: 'password', type: 'string', format: 'password'),
                    new OA\Property(property: 'clearPassword', type: 'boolean', default: false),
                    new OA\Property(property: 'fromAddress', type: 'string', format: 'email'),
                    new OA\Property(property: 'fromName', type: 'string'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Сохранённые настройки (без пароля)',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/MailSettings'),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 403, description: 'Недостаточно прав (не администратор)'),
            new OA\Response(response: 422, description: 'Некорректные настройки'),
        ],
    )]
    #[Route('', methods: ['POST'])]
    public function save(
        #[MapRequestPayload] SohranitNastroikiPochti $command,
        SohranitNastroikiPochtiUseCase $useCase,
    ): JsonResponse {
        return $this->vypolnit(static fn (): array => $useCase->handle($command)->toArray());
    }

    #[OA\Post(
        path: '/api/admin/mailSettings/test',
        operationId: 'admin_mail_settings_test',
        summary: 'Отправить тестовое письмо (администратор)',
        tags: ['Settings'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'recipient', type: 'string', format: 'email'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Тестовое письмо отправлено',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/MailTestResult'),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 403, description: 'Недостаточно прав (не администратор)'),
            new OA\Response(response: 422, description: 'Почта не настроена или получатель некорректен'),
            new OA\Response(response: 502, description: 'Ошибка отправки через SMTP'),
        ],
    )]
    #[Route('/test', methods: ['POST'])]
    public function test(
        #[MapRequestPayload] ProveritPochtu $command,
        ProveritPochtuUseCase $useCase,
    ): JsonResponse {
        return $this->vypolnit(static function () use ($useCase, $command): array {
            $useCase->handle($command);

            return ['sent' => true];
        });
    }

    #[OA\Get(
        path: '/api/admin/mailSettings/status',
        operationId: 'admin_mail_settings_status',
        summary: 'Статус эффективной конфигурации почты (администратор)',
        tags: ['Settings'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Источник настроек, признак готовности и недостающие поля',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(property: 'data', ref: '#/components/schemas/MailStatus'),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 403, description: 'Недостаточно прав (не администратор)'),
        ],
    )]
    #[Route('/status', methods: ['GET'])]
    public function status(PoluchitStatusPochtyQuery $query): JsonResponse
    {
        return $this->vypolnit(static fn (): array => $query->handle()->toArray());
    }

    /**
     * @param callable(): array<string, mixed> $deistvie
     */
    private function vypolnit(callable $deistvie): JsonResponse
    {
        try {
            return $this->json(Response::success($deistvie()));
        } catch (NastroikiPochtiNevalidny $exception) {
            return $this->oshibka('mail_settings.validation_failed', $exception->getFields());
        } catch (\DomainException $exception) {
            return $this->oshibka($exception->getMessage());
        }
    }

    /**
     * @param list<string> $fields
     */
    private function oshibka(string $code, array $fields = []): JsonResponse
    {
        $status = match (true) {
            $code === 'mail_settings.validation_failed' => 422,
            $code === 'mail_settings.not_configured' => 422,
            $code === 'mail_settings.invalid_recipient' => 422,
            str_starts_with($code, 'mail_settings.invalid_') => 422,
            str_ends_with($code, '_too_long') => 422,
            $code === 'mail_settings.send_failed' => 502,
            $code === 'mail_settings.invalid_dsn' => 502,
            default => 500,
        };

        $payload = ['message' => $code, 'code' => $code];

        if ($fields !== []) {
            $payload['fields'] = $fields;
        }

        return new JsonResponse(Response::fail($payload), $status);
    }
}
