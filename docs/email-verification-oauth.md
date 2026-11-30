# Подтверждение email и OAuth

## Самостоятельная регистрация

1. `POST /api/account/requestRegistration` создаёт аккаунт `ROLE_PENDING` с
   `is_email_verified = false` и отправляет 6-значный код на email.
2. Пользователь вводит код на `/verify-email`.
3. `POST /api/account/verifyEmail` подтверждает email и отправляет
   администраторам уведомление о заявке на активацию.
4. Администратор активирует аккаунт через `/api/account/activateByAdmin`.
5. До активации пользователь видит только `/pending`.

`is_email_verified = false` блокирует активацию администратором: сначала
пользователь должен подтвердить email.

## Добавление администратором

`POST /api/account/register` создаёт сразу активный и подтверждённый аккаунт.
Пароль генерирует система и отправляет письмом.

## OAuth Google/GitHub

Поток:

1. `GET /api/oauth/{provider}/redirect` — backend формирует подписанный
   `state` и редиректит на провайдера.
2. `GET /api/oauth/{provider}/callback` — обмен кода на токен, получение
   verified email, поиск/создание аккаунта.
3. Backend редиректит на frontend `/oauth/callback?code=<one-time>`.
4. Frontend обменивает одноразовый код через `POST /api/oauth/exchange` на
   JWT и refresh-токен.

Правила:

- провайдер обязан вернуть verified email;
- если `SocialIdentity` уже существует, вход идёт в связанный аккаунт;
- если verified email уже есть в `jwt_user`, identity привязывается к
  существующему аккаунту; пароль и роли не меняются;
- если email новый, создаётся `ROLE_PENDING`-аккаунт с подтверждённым email,
  администраторы сразу получают уведомление;
- заблокированный или системный аккаунт — ошибка.

## Переменные окружения

```dotenv
EMAIL_VERIFICATION_TTL=900
EMAIL_VERIFICATION_MAX_ATTEMPTS=5
EMAIL_VERIFICATION_RESEND_COOLDOWN=60

OAUTH_GOOGLE_CLIENT_ID=
OAUTH_GOOGLE_CLIENT_SECRET=
OAUTH_GITHUB_CLIENT_ID=
OAUTH_GITHUB_CLIENT_SECRET=
OAUTH_REDIRECT_BASE_URL=http://localhost:8082
OAUTH_FRONTEND_URL=http://localhost:8083
OAUTH_STATE_SECRET=change-me-in-production
OAUTH_STATE_TTL=600
OAUTH_EXCHANGE_CODE_TTL=120
```

`OAUTH_REDIRECT_BASE_URL` — публичный адрес backend. Callback-URL, который
нужно зарегистрировать у провайдера:

- Google: `${OAUTH_REDIRECT_BASE_URL}/api/oauth/google/callback`
- GitHub: `${OAUTH_REDIRECT_BASE_URL}/api/oauth/github/callback`

`OAUTH_FRONTEND_URL` — публичный адрес frontend, куда backend возвращает
пользователя после callback.

## Настройка провайдеров

### Google

1. Google Cloud Console → APIs & Services → Credentials → OAuth client ID.
2. Тип: Web application.
3. Authorized redirect URI: `.../api/oauth/google/callback`.
4. Scopes: `openid`, `email`, `profile`.
5. Заполнить `OAUTH_GOOGLE_CLIENT_ID` и `OAUTH_GOOGLE_CLIENT_SECRET`.

### GitHub

1. GitHub → Settings → Developer settings → OAuth Apps → New OAuth App.
2. Authorization callback URL: `.../api/oauth/github/callback`.
3. Заполнить `OAUTH_GITHUB_CLIENT_ID` и `OAUTH_GITHUB_CLIENT_SECRET`.

Если провайдер не настроен, `/api/oauth/providers` его не возвращает, и
кнопка входа не отображается.

## Миграции

```bash
php bin/console doctrine:migrations:migrate --no-interaction
```

Миграция `Version20261126000000` добавляет `jwt_user.is_email_verified` и
таблицы `account_email_verification`, `account_social_identity`,
`oauth_exchange_code`.

## Проверка почты локально

По умолчанию `MAILER_DSN=null://null`, письма никуда не уходят. Для проверки
используйте Mailpit/MailHog и задайте реальный DSN, например:

```dotenv
MAILER_DSN=smtp://mailpit:1025
```

## Настройка почты из административного интерфейса

Администратор может настроить SMTP прямо в интерфейсе, без правки `.env`.
Настройки из БД имеют приоритет над `MAILER_DSN`; при неполной или отключённой
конфигурации БД используется fallback на `MAILER_DSN`.

### Доступ и навигация

- Страница `/admin/mail` доступна только администраторам (`ROLE_ADMIN`).
- В боковом меню — пункт «Почта» (`mail.title`/`mail.sidebar`).
- Если почта не настроена, в шапке приложения показывается индикатор
  «Почта не настроена» с подсказкой и ссылкой на `/admin/mail`
  (`app.header.mail_not_configured`, `app.header.mail_not_configured_hint`).

### Поля формы

| Поле | Тип / значения | Примечание |
|------|----------------|-----------|
| `enabled` | boolean | Включает использование настроек из БД. |
| `host` | строка, до 255 | SMTP-хост. |
| `port` | int, 1..65535 | По умолчанию 587. |
| `encryption` | `none` \| `ssl` \| `tls` | Влияет на DSN (`smtp://`/`smtps://`). |
| `username` | строка, до 255 | Может быть пустым для анонимного relay. |
| `password` | строка (write-only) | Никогда не возвращается API. |
| `fromAddress` | email, до 255 | Адрес отправителя по умолчанию. |
| `fromName` | строка, до 128 | Отображаемое имя отправителя. |

Пароль:

- API **никогда** не возвращает пароль или шифротекст — только `hasPassword`.
- Пустой `password` при сохранении сохраняет ранее записанный пароль.
- `clearPassword = true` явно удаляет сохранённый пароль.
- Если `username` задан, наличие сохранённого пароля обязательно: такая
  конфигурация считается неполной.

### Хранение

- Singleton-строка `system_mail_settings` с `id = 1`
  (`App\Settings\Business\Model\NastroikiPochti::ID`).
- Пароль хранится только как шифротекст AES-256-GCM. Ключ —
  `MAIL_SETTINGS_KEY` (base64 ровно 32 байта), получается через модуль
  `Secrets` (`KeyPurpose::MAIL_SETTINGS`), не напрямую из `$_ENV`.
- AAD фиксирован: `system_mail_settings:1:password`
  (`NastroikiPochti::AAD_PAROLYA`). Смена AAD или `id` строки делает
  сохранённые пароли нерасшифровываемыми.

### Приоритет и fallback

`App\Settings\Business\Utils\DeystvuyushchieNastroikiPochti`:

- `source=db` — строка существует, `enabled = true` и конфигурация структурно
  полна (есть host, корректный port и from-адрес; при заданном username есть
  пароль);
- `source=env` — БД выключена/неполна, но `MAILER_DSN` задан и не начинается с
  `null://`;
- `source=none` — ни БД, ни валидного fallback; `configured = false`, в шапке
  показывается предупреждение.

`missingFields` (в API — `missingFields`) возвращает недостающие поля БД
(`host`, `port`, `from_address`, `password`) только когда строка существует и
включена; выключенная конфигурация намеренно не считается «неполной».

### Применение во время отправки

- `App\Settings\Infra\Mail\TransportPochty` — декоратор сервиса
  `mailer.transports` (`#[AsDecorator('mailer.transports')]`).
- Рендеринг `TemplatedEmail` не затронут: Twig-рендерер — слушатель событий
  mailer, он отрабатывает до `TransportInterface::send()`.
- Декоратор передаёт письмо без изменений во внутренний транспорт в двух
  случаях: явный заголовок `X-Transport`; БД не является авторитетной.
- При авторитетной БД пароль расшифровывается, DSN собирается
  `PostroitelDsnPochty`, транспорт создаётся фабрикой и **кэшируется по
  `updated_at`** — повторная сборка только после изменения настроек.
- Для включённой и полной БД-конфигурации **нет** тихого fallback: при ошибке
  расшифровки или сборки DSN наружу выбрасывается санитизированный
  `TransportException` (`mail_settings.decrypt_failed` /
  `mail_settings.invalid_dsn`) без DSN, логина, пароля и ключевого материала;
  исходная причина остаётся только в `previous`.

### Тестовое письмо

- `POST /api/admin/mailSettings/test` отправляет письмо через
  `MailerInterface`, то есть через текущую эффективную конфигурацию
  (декоратор применит настройки БД или fallback).
- Получатель — явный `recipient` из запроса; если пусто, используется email
  текущего администратора.
- Тема и тело локализованы (`mail_settings.test.subject` /
  `mail_settings.test.body`).
- Ошибки отправки транслируются как `mail_settings.send_failed` без раскрытия
  DSN/пароля; невалидный получатель — `mail_settings.invalid_recipient`.

### Эксплуатация

- `MAIL_SETTINGS_KEY` генерирует установщик (`install.sh`,
  `openssl rand -base64 32`) и требует `app:secrets:health` в списке
  обязательных секретов. Пустое или некорректное значение обнаруживается этой
  командой.
- Ротация `MAIL_SETTINGS_KEY` **делает ранее сохранённые SMTP-пароли
  нерасшифровываемыми** (онлайн-перешифрования нет). После ротации ключа
  нужно заново ввести SMTP-пароль в `/admin/mail` (или очистить настройки БД и
  остаться на `MAILER_DSN`).
- Подробности ротации — в `unitman-release/docs/secrets.md`
  (`#mail_settings_key`).

> Административные системные уведомления о не настроенной почте **намеренно не
> реализованы**. Предупреждение существует только в интерфейсе в виде
> индикатора в шапке и статуса на `/admin/mail`.
