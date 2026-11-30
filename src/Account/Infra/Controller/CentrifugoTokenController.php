<?php

declare(strict_types=1);

namespace App\Account\Infra\Controller;

use App\Account\Business\Model\JWTUser;
use App\Account\Infra\Service\HmacCentrifugoConnectionTokenIssuer;
use App\Utils\Model\Reponse\Response;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Выдаёт браузеру connection-токен Centrifugo для текущей сессии.
 *
 * Эндпоинт закрыт общим правилом `^/api → ROLE_USER`: неактивированный
 * аккаунт (ROLE_PENDING) получит 403. Токен привязан к id текущего
 * пользователя, поэтому подставить чужой идентификатор нельзя.
 */
#[Route('/api/account')]
final class CentrifugoTokenController extends AbstractController
{
    #[OA\Post(
        path: '/api/account/centrifugoToken',
        summary: 'Выдать connection-токен Centrifugo',
        description: 'Возвращает JWT HS256 для подключения к Centrifugo. '
            . 'Подписан общим секретом CENTRIFUGO_SECRET, `sub` — id текущего аккаунта. '
            . 'Короткоживущий: клиент запрашивает новый при переподключении.',
        tags: ['Account'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Connection-токен',
                content: new OA\JsonContent(
                    required: ['status', 'data'],
                    properties: [
                        new OA\Property(property: 'status', type: 'string', enum: ['success'], example: 'success'),
                        new OA\Property(
                            property: 'data',
                            required: ['token'],
                            properties: [
                                new OA\Property(property: 'token', type: 'string', example: 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...'),
                            ],
                            type: 'object',
                        ),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Не авторизован'),
            new OA\Response(response: 403, description: 'Недостаточно прав (security.access_denied)'),
        ],
    )]
    #[Route('/centrifugoToken', methods: ['POST'])]
    public function __invoke(HmacCentrifugoConnectionTokenIssuer $issuer): HttpResponse
    {
        $user = $this->getUser();

        if (!$user instanceof JWTUser) {
            throw new AccessDeniedException('account.unauthorized');
        }

        return $this->json(Response::success([
            'token' => $issuer->vydat($user->getId()),
        ]));
    }
}
