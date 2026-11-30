<?php

declare(strict_types=1);

/**
 * Применяет политику AI-инструментов к сгенерированному docs/openapi.json.
 *
 * Зачем: подключить к AI-помощнику все безопасные бизнес-эндпоинты, не
 * размечая вручную ~200 OA-атрибутов в 30 контроллерах и не рискуя
 * рассинхронизацией. Скрипт запускается сразу после `nelmio:apidoc:dump`
 * (см. composer-скрипт `openapi-dump`) и проставляет `x-ai-*` по единой
 * декларативной политике.
 *
 * Политика (fail-closed):
 *  - внутренние, раннерные, публичные auth- и секретосодержащие операции
 *    полностью исключаются из AI-манифеста;
 *  - всё остальное включается как инструмент;
 *  - админские операции получают `x-ai-roles: ["ROLE_ADMIN"]`;
 *  - мутации требуют подтверждения (`x-ai-confirm: true`);
 *  - операции с запрещёнными именами свойств (пароли/токены/API-ключи)
 *    исключаются автоматически, чтобы не нарушить
 *    `check-no-credentials-in-contracts.php`.
 *
 * Окончательная граница безопасности — серверные проверки `isAdmin()`:
 * `x-ai-roles` лишь убирает инструмент из контекста модели. Для не-админа
 * админский use case теперь бросает AccessDeniedHttpException (403), и
 * AI-чат показывает понятное сообщение.
 *
 * Использование:
 *   php scripts/apply-ai-tools-policy.php [--check]
 *
 * `--check` ничего не пишет и завершается с кодом 1, если файл устарел.
 */

$root = dirname(__DIR__);
$target = $root . '/docs/openapi.json';

if (!is_file($target)) {
    fwrite(STDERR, "[apply-ai-tools-policy] Не найден docs/openapi.json — сначала выполните composer openapi-dump\n");
    exit(1);
}

$checkOnly = in_array('--check', $argv, true);

/**
 * Префиксы путей, которые никогда не становятся AI-инструментами.
 * `/api/runner/` исключён целиком, кроме явного исключения `/api/runner/list`.
 *
 * @return list<string>
 */
function ai_excluded_prefixes(): array
{
    return [
        '/api/internal',
        '/api/ai',
        '/api/oauth',
        '/api/login',
        '/api/account/login',
        '/api/account/refreshToken',
        // Connection-токен Centrifugo — секрет транспорта: ответ содержит
        // поле `token`, а AI-инструментам такие операции недоступны.
        '/api/account/centrifugoToken',
        '/api/account/logout',
        '/api/account/requestRegistration',
        '/api/account/verifyEmail',
        '/api/account/resendEmailVerification',
        '/api/account/myStatus',
        '/api/account/changeMyPassword',
        '/api/account/changePasswordByAdmin',
        '/api/account/opencode',
        '/api/admin/mailSettings',
        '/api/lichniyToken',
        '/api/runner',
        '/api/issue',
        '/api/resolve',
    ];
}

/**
 * Единственные раннерные операции, которые доступны человеку-админу.
 *
 * @return list<string>
 */
function ai_runner_allowlist(): array
{
    return ['/api/runner/list'];
}

/**
 * Полностью выключенные операции (по `operationId`). Публичные VCS-hook'и и
 * прочие callback-и не должны вызываться моделью.
 *
 * @return list<string>
 */
function ai_excluded_operations(): array
{
    return [
        'post_app_unitman_infra_project_hook',
        'opencode_session_skills',
    ];
}

/**
 * Админские операции: видны только `ROLE_ADMIN`. Список намеренно
 * консервативный — если админская операция здесь отсутствует, сервер всё
 * равно вернёт 403, а пользователь увидит понятное сообщение.
 *
 * @return list<string>
 */
function ai_admin_operations(): array
{
    return [
        // Account
        'post_app_account_infra_account_register',
        'post_app_account_infra_account_changepasswordbyadmin',
        'post_app_account_infra_account_changenicknamebyadmin',
        'post_app_account_infra_account_changerolebyadmin',
        'post_app_account_infra_account_changeemail',
        'post_app_account_infra_account_block',
        'post_app_account_infra_account_unblock',
        'post_app_account_infra_account_poluchitvsehpolzovateleidlyadministrorovaniya',
        'post_app_account_infra_account_activatebyadmin',
        // Runner
        'get_app_runner_infra_runner_list',
        // Repo
        'post_app_unitman_infra_repo_list',
        'post_app_unitman_infra_repo_activelist',
        'post_app_unitman_infra_repo_add',
        'post_app_unitman_infra_repo_delete',
        'post_app_unitman_infra_repo_changecredentials',
        'post_app_unitman_infra_repo_checkaccess',
        // Project
        'post_app_unitman_infra_project_list',
        'post_app_unitman_infra_project_add',
        'post_app_unitman_infra_project_forceremove',
        'post_app_unitman_infra_project_remove',
        'post_app_unitman_infra_project_enable',
        'post_app_unitman_infra_project_disable',
        'post_app_unitman_infra_project_updatedata',
        'post_app_unitman_infra_project_adduser',
        'post_app_unitman_infra_project_removeuser',
        'post_app_unitman_infra_project_userslist',
        'post_app_unitman_infra_project_variableslist',
        'post_app_unitman_infra_project_addvariable',
        'post_app_unitman_infra_project_removevariable',
        'post_app_unitman_infra_project_izmenitperemenuyu',
        'post_app_unitman_infra_project_obnovitnastroikihuka',
        'post_app_unitman_infra_project_ustanovitzashishennievetki',
        'post_app_unitman_infra_project_postavitvocherednaudalenie',
        'post_app_unitman_infra_project_statistikapoproektam',
        'post_app_unitman_infra_project_poluchitvipolneniezadachirunnera',
        'post_app_unitman_infra_project_poluchitshagizadachirunnera',
        'post_app_unitman_infra_project_byuserid',
        'post_app_unitman_infra_projectwebhook_add',
        'post_app_unitman_infra_projectwebhook_spisok',
        'post_app_unitman_infra_projectwebhook_otkluchit',
        'post_app_unitman_infra_projectwebhook_vkluchit',
        'post_app_unitman_infra_projectwebhook_udalit',
        'post_app_unitman_infra_projectwebhook_read',
        'post_app_unitman_infra_projectwebhook_obnovit',
        'post_app_unitman_infra_projectwebhook_poluchitsobitiyawebhooka',
        // Unit
        'post_app_unitman_infra_unit_pometitkakslomanii',
    ];
}

/**
 * Явные `x-ai-deps`, сохраняемые политикой.
 *
 * @return array<string, list<string>>
 */
function ai_operation_deps(): array
{
    return [
        'post_app_unitman_infra_project_add' => [
            'post_app_unitman_infra_repo_list',
            'post_app_unitman_infra_repo_typelist',
        ],
    ];
}

/**
 * Ключевые слова мутирующих operationId. Если операция меняет данные —
 * требуется явное подтверждение пользователя до HTTP-вызова.
 */
function ai_is_mutating(string $method, string $operationId): bool
{
    $haystack = strtolower($operationId);

    if (in_array($method, ['put', 'patch', 'delete'], true)) {
        return true;
    }

    $keywords = [
        'add', 'sozdat', 'create', 'delete', 'udalit', 'remove', 'force',
        'update', 'izmenit', 'izmenen', 'change', 'block', 'unblock',
        'activate', 'zapolnit', 'sobrat', 'obnovit', 'rebuild', 'podgotovit',
        'sbrosit', 'zapustit', 'ostanovit', 'prikrepit', 'otkrepit',
        'vklyuchit', 'vykluchit', 'otkluchit', 'vkluchit', 'nastroit',
        'poumolchaniyu', 'arhivirovat', 'vosstanovit', 'vipolnit',
        'otmetit', 'pometit', 'upload', 'finalize', 'subscribe',
        'unsubscribe', 'pereproverit', 'confirm', 'dobavit', 'register',
        'prompt', 'otvetit',
    ];

    foreach ($keywords as $keyword) {
        if (str_contains($haystack, $keyword)) {
            return true;
        }
    }

    return false;
}

/** @return list<string> */
function ai_forbidden_keys(): array
{
    return [
        'token',
        'refreshtoken',
        'password',
        'secret',
        'apikey',
        'privatekey',
        'tokencipher',
        'credential',
        'credentials',
        'authorization',
        'setcookie',
    ];
}

function ai_normalize_key(string $key): string
{
    return strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', $key));
}

/**
 * Рекурсивно собирает имена свойств схемы, включая локальные $ref.
 *
 * @param array<string, mixed> $schema
 * @param array<string, mixed> $document
 * @param array<string, true>  $seenRefs
 *
 * @return list<string>
 */
function ai_collect_schema_keys(array $schema, array $document, array &$seenRefs = []): array
{
    $keys = [];

    if (isset($schema['$ref']) && is_string($schema['$ref'])) {
        $ref = $schema['$ref'];

        if (!isset($seenRefs[$ref]) && str_starts_with($ref, '#/')) {
            $seenRefs[$ref] = true;
            $node = $document;

            foreach (explode('/', substr($ref, 2)) as $segment) {
                $segment = str_replace(['~1', '~0'], ['/', '~'], $segment);

                if (!is_array($node) || !array_key_exists($segment, $node)) {
                    $node = null;
                    break;
                }

                $node = $node[$segment];
            }

            if (is_array($node)) {
                $keys = array_merge($keys, ai_collect_schema_keys($node, $document, $seenRefs));
            }
        }

        return $keys;
    }

    if (isset($schema['properties']) && is_array($schema['properties'])) {
        foreach ($schema['properties'] as $name => $propertySchema) {
            $keys[] = (string) $name;

            if (is_array($propertySchema)) {
                $keys = array_merge($keys, ai_collect_schema_keys($propertySchema, $document, $seenRefs));
            }
        }
    }

    if (isset($schema['items']) && is_array($schema['items'])) {
        $keys = array_merge($keys, ai_collect_schema_keys($schema['items'], $document, $seenRefs));
    }

    foreach (['allOf', 'anyOf', 'oneOf', 'prefixItems'] as $combiner) {
        if (!isset($schema[$combiner]) || !is_array($schema[$combiner])) {
            continue;
        }

        foreach ($schema[$combiner] as $subSchema) {
            if (is_array($subSchema)) {
                $keys = array_merge($keys, ai_collect_schema_keys($subSchema, $document, $seenRefs));
            }
        }
    }

    if (isset($schema['additionalProperties']) && is_array($schema['additionalProperties'])) {
        $keys = array_merge(
            $keys,
            ai_collect_schema_keys($schema['additionalProperties'], $document, $seenRefs),
        );
    }

    return $keys;
}

/**
 * Возвращает true, если операция принимает или публикует свойство с
 * запрещённым именем (пароль/токен/ключ).
 *
 * @param array<string, mixed> $operation
 * @param array<string, mixed> $document
 */
function ai_operation_exposes_secrets(array $operation, array $document): bool
{
    $keys = [];
    $seenRefs = [];

    if (isset($operation['parameters']) && is_array($operation['parameters'])) {
        foreach ($operation['parameters'] as $parameter) {
            if (!is_array($parameter)) {
                continue;
            }

            if (isset($parameter['name'])) {
                $keys[] = (string) $parameter['name'];
            }

            if (isset($parameter['schema']) && is_array($parameter['schema'])) {
                $keys = array_merge($keys, ai_collect_schema_keys($parameter['schema'], $document, $seenRefs));
            }
        }
    }

    $requestBody = $operation['requestBody'] ?? null;

    if (is_array($requestBody) && isset($requestBody['content']) && is_array($requestBody['content'])) {
        foreach ($requestBody['content'] as $media) {
            if (is_array($media) && isset($media['schema']) && is_array($media['schema'])) {
                $keys = array_merge($keys, ai_collect_schema_keys($media['schema'], $document, $seenRefs));
            }
        }
    }

    $forbidden = ai_forbidden_keys();

    foreach ($keys as $key) {
        if (in_array(ai_normalize_key($key), $forbidden, true)) {
            return true;
        }
    }

    return false;
}

/**
 * Определяет, нужно ли исключить операцию из AI-манифеста.
 *
 * @param array<string, mixed> $operation
 * @param array<string, mixed> $document
 */
function ai_should_exclude(string $path, array $operation, array $document): bool
{
    foreach (ai_excluded_prefixes() as $prefix) {
        if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
            if (!in_array($path, ai_runner_allowlist(), true)) {
                return true;
            }
        }
    }

    $operationId = isset($operation['operationId']) && is_string($operation['operationId'])
        ? $operation['operationId']
        : '';

    if ($operationId === '') {
        return true;
    }

    if (in_array($operationId, ai_excluded_operations(), true)) {
        return true;
    }

    if (preg_match('/(broker|credential|issue_runner)/i', $operationId) === 1) {
        return true;
    }

    if (ai_operation_exposes_secrets($operation, $document)) {
        return true;
    }

    return ($operation['x-ai-enabled'] ?? null) === false;
}

/**
 * Удаляет устаревшие расширения `x-ai-*` у исключённой операции.
 *
 * @param array<string, mixed> $operation
 */
function ai_clear_operation(array &$operation): void
{
    foreach (array_keys($operation) as $key) {
        if (str_starts_with((string) $key, 'x-ai-')) {
            unset($operation[$key]);
        }
    }
}

/**
 * Применяет политику к одной операции. Возвращает `true`, если изменено.
 *
 * @param array<string, mixed> $operation
 * @param array<string, mixed> $document
 */
function ai_apply_operation(
    string $method,
    string $path,
    array &$operation,
    array $document,
    array $adminOperations,
    array $deps,
): bool {
    if (ai_should_exclude($path, $operation, $document)) {
        return false;
    }

    $operationId = (string) $operation['operationId'];

    $roles = in_array($operationId, $adminOperations, true) ? ['ROLE_ADMIN'] : [];

    $operation['x-ai-enabled'] = true;
    $operation['x-ai-roles'] = $roles;
    $operation['x-ai-confirm'] = ai_is_mutating($method, $operationId);
    $operation['x-ai-deps'] = $deps[$operationId] ?? [];

    return true;
}

$raw = (string) file_get_contents($target);

try {
    $document = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $exception) {
    fwrite(STDERR, '[apply-ai-tools-policy] docs/openapi.json не является валидным JSON: ' . $exception->getMessage() . "\n");
    exit(2);
}

if (!is_array($document) || !isset($document['paths']) || !is_array($document['paths'])) {
    fwrite(STDERR, "[apply-ai-tools-policy] В docs/openapi.json отсутствует paths\n");
    exit(2);
}

$adminOperations = ai_admin_operations();
$deps = ai_operation_deps();
$methods = ['get', 'post', 'put', 'patch', 'delete'];
$enabled = 0;
$excluded = 0;

foreach ($document['paths'] as $path => &$pathItem) {
    if (!is_array($pathItem)) {
        continue;
    }

    foreach ($methods as $method) {
        if (!isset($pathItem[$method]) || !is_array($pathItem[$method])) {
            continue;
        }

        $applied = ai_apply_operation(
            $method,
            (string) $path,
            $pathItem[$method],
            $document,
            $adminOperations,
            $deps,
        );

        if ($applied) {
            $enabled++;
        } else {
            ai_clear_operation($pathItem[$method]);
            $excluded++;
        }
    }
}

unset($pathItem);

if ($enabled === 0) {
    fwrite(STDERR, "[apply-ai-tools-policy] Политика не включила ни одной операции — это ошибка конфигурации\n");
    exit(2);
}

$serialized = json_encode(
    $document,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
) . "\n";

if ($checkOnly) {
    if ($raw !== $serialized) {
        fwrite(
            STDERR,
            "[apply-ai-tools-policy] docs/openapi.json устарел по политике AI. "
            . "Выполните composer openapi-dump и закоммитьте результат.\n",
        );
        exit(1);
    }

    echo "[apply-ai-tools-policy] Политика AI актуальна: {$enabled} инструментов, {$excluded} исключено.\n";
    exit(0);
}

file_put_contents($target, $serialized);

echo "[apply-ai-tools-policy] Записано docs/openapi.json: {$enabled} инструментов, {$excluded} исключено.\n";
