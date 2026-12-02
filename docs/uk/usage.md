# Інструкція з використання jForms

jForms приймає відправлення форм, перевіряє їх на сервері, зберігає дозволені дані у форматі JSON і показує відповіді в менеджері. Форми створюються звичайною розміткою Blade/HTML; браузер не передає назву форми чи правила валідації.

## 1. Встановлення та підготовка бази даних

Виконайте команди з каталогу `core/` Evolution CMS:

```sh
php artisan package:installrequire jevo/jforms "^1.0"
php artisan migrate
php artisan vendor:publish --tag=jforms-config
php artisan vendor:publish --tag=jforms-assets
```

Файл конфігурації буде опубліковано сюди:

```text
core/custom/config/jevo/jforms.php
```

Якщо в старій інсталяції є `core/custom/config/jforms.php`, перенесіть його налаштування `forms` у новий файл `jevo/jforms.php`. Поки нового файла немає, пакет тимчасово підтримує старий шлях.

## 2. Налаштування форм

Ключ масиву — це ключ форми. Використовуйте літери, цифри, `_` або `-`; ключ входить до POST-маршруту `/jforms/{form}`.

```php
<?php

return [
    'forms' => [
        'appointment' => [
            'name' => 'Запит на прийом',
            'success_message' => 'Дякуємо! Ми скоро з вами зв’яжемося.',
            'rules' => [
                'name' => ['required', 'string', 'max:120'],
                'phone' => ['required', 'string', 'max:40'],
                'email' => ['nullable', 'email:rfc', 'max:190'],
            ],
            'messages' => [
                'phone.required' => 'Вкажіть номер телефону.',
            ],
            'honeypot' => 'website',
            'rate_limit' => [
                'attempts' => 10,
                'decay_seconds' => 60,
            ],
            'token_ttl_seconds' => 3600,
        ],
    ],
];
```

Доступні налаштування:

| Налаштування | Призначення |
| --- | --- |
| `name` | Назва форми, яка відображається в менеджері. |
| `success_message` | Повідомлення після успішного збереження відповіді. |
| `rules` | Правила валідації Laravel. Ці ключі також визначають, які поля дозволено зберігати. |
| `messages` | Необов’язкові повідомлення Laravel, наприклад `phone.required`. |
| `honeypot` | Назва прихованого поля для відсікання ботів. За замовчуванням — `website`. |
| `rate_limit.attempts` | Кількість спроб з однієї IP-адреси для цієї форми за період. За замовчуванням — `10`. |
| `rate_limit.decay_seconds` | Період обмеження у секундах для IP. За замовчуванням — `60`; значення менші за `60` буде збільшено до `60`. |
| `rate_limit.global_attempts` | Максимальна кількість спроб з усіх IP-адрес разом. За замовчуванням — `120`. |
| `rate_limit.global_decay_seconds` | Період глобального обмеження у секундах. За замовчуванням — `60`. |
| `max_payload_bytes` | Максимальний розмір запиту у байтах. За замовчуванням — `16384` (16 КБ). |
| `token_ttl_seconds` | Строк дії підписаного одноразового токена. За замовчуванням — `3600` секунд; дозволено від 60 секунд до 24 годин. |

Працюють стандартні правила валідації Laravel. Поля, яких немає в `rules`, відкидаються, навіть якщо браузер їх надіслав. Якщо змінити `name`, попередні відповіді не зміняться: у них збережеться назва, яка була на момент відправлення.

## 3. Додайте Blade-форму

Маршрут пакета приймає відправлення за адресою `POST /jforms/{form}`. JS надсилає JSON через AJAX; якщо JS не завантажився, HTML-форма також обробляється і повертає відвідувача на попередню сторінку. Вкажіть налаштований ключ форми й додайте CSRF-токен:

```blade
<form id="appointment-form" data-jforms-form data-jforms-token-url="{{ route('jForms.token', ['form' => 'appointment']) }}" action="{{ route('jForms.submit', ['form' => 'appointment']) }}" method="post">
    @csrf
    <input type="hidden" name="_jforms_token" value="{{ app(\Jevo\JForms\SubmissionService::class)->issueToken('appointment') }}">
    <label>
        Ім’я
        <input name="name" autocomplete="name" required maxlength="120">
    </label>
    <label>
        Телефон
        <input name="phone" type="tel" autocomplete="tel" required maxlength="40">
    </label>
    <label>
        Email
        <input name="email" type="email" autocomplete="email">
    </label>

    <div class="form-honeypot" aria-hidden="true">
        <label>Залиште це поле порожнім <input name="website" type="text" tabindex="-1" autocomplete="off"></label>
    </div>

    <button type="submit">Надіслати</button>
    <p id="appointment-status" role="status" aria-live="polite"></p>
</form>
```

Для `.form-honeypot` використовуйте CSS, який візуально приховує поле, але залишає його в HTML. Звичайний відвідувач має залишити це поле порожнім.

```css
.form-honeypot {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
}
```

## 4. Надсилання через AJAX

Опублікуйте JS-файл командою `php artisan vendor:publish --tag=jforms-assets`. Вихідний код — `resources/js/jforms.js`, стиснена версія — `resources/js/jforms.min.js`. Якщо Blade-шаблон містить форму з атрибутом `data-jforms-form`, пакет автоматично додає скрипт `/assets/modules/jforms/jforms.min.js`; вручну підключати його не потрібно. Скрипт не залежить від теми чи jQuery; перед відправленням отримує свіжий `_jforms_token`, надсилає JSON із CSRF-токеном і показує результат у `[data-jforms-status]`:

```blade
<p id="appointment-status" data-jforms-status role="status" aria-live="polite"></p>
```

### Сторонні сповіщення

Після відправлення форма генерує події `jforms:success` або `jforms:error`. Вони спливають до `document`; текст повідомлення доступний у `event.detail.message`, а для помилки HTTP-код — у `event.detail.status`. Підпишіть потрібну бібліотеку сповіщень у власному JS-файлі:

```js
document.addEventListener('jforms:success', (event) => {
    Swal.fire({ icon: 'success', text: event.detail.message });
});

document.addEventListener('jforms:error', (event) => {
    Swal.fire({ icon: 'error', text: event.detail.message });
});
```

Тут `Swal.fire()` — приклад для SweetAlert2. Для Toastify, Notyf або іншої бібліотеки замініть його на її метод показу повідомлень. Саму сторонню бібліотеку та цей підписчик підключайте окремо; пакет jForms не додає зовнішні залежності.

### Серверна подія Evolution CMS

Міграція пакета реєструє штатну подію плагінів `OnJFormsSubmission`. Вона викликається лише після збереження відповіді та передає плагіну `$responseId`, `$formKey`, `$formName` і перевірені та очищені `$data`:

```php
// У плагіні Evolution CMS, підписаному на OnJFormsSubmission:
if ($formKey === 'contact') {
    $phone = $data['phone'] ?? '';
    // Надішліть email, SMS, повідомлення в Telegram або викличте іншу інтеграцію.
}
```

Підпишіть потрібний плагін на `OnJFormsSubmission` у менеджері. Подія працює як для форм із конфігурації, так і для форм, надісланих через `submitDefinition()`.

## 5. Захист і відповіді сервера

- **CSRF:** маршрут працює в middleware-групі `web`. Додайте `@csrf` і передавайте токен у заголовку `X-CSRF-TOKEN`.
- **Одноразовий токен:** сервер підписує випадковий токен ключем програми, прив’язує його до ключа форми та строку дії. Після успішного збереження хеш токена записується в унікальне поле БД; повторне або паралельне використання відхиляється. Після успіху JS отримує наступний токен.
- **AJAX:** JS надсилає `Content-Type: application/json` і `Accept: application/json`. Звичайне HTML-відправлення також підтримується як резервний варіант.
- **Дозволені поля:** сервер перевіряє і зберігає лише поля, вказані у `rules`. Не формуйте правила чи назву форми з даних запиту.
- **Валідація:** перед записом Laravel перевіряє значення та обрізає пробіли в рядках. Помилки повертаються у JSON зі статусом `422`.
- **Honeypot:** приховане поле має бути присутнім і порожнім; заповнене або відсутнє поле відхиляється зі статусом `422`.
- **Обмеження частоти:** ліміт ведеться окремо для кожної форми та IP-адреси. Після перевищення повертається `429`. Невдалі спроби також враховуються.
- **Розмір запиту:** запити понад `max_payload_bytes` відхиляються зі статусом `413`.
- **Збереження:** у JSON-колонку `data` таблиці `jforms_responses` записуються лише перевірені значення, а також ключ і назва форми та час відправлення. Завантаження файлів не підтримується.
- **Приватність даних:** jForms зберігає значення в базі як JSON і не шифрує їх. Зберігайте лише необхідну сайту інформацію, обмежте доступ до менеджера та бази даних і видаляйте застарілі записи.

Honeypot і обмеження частоти зменшують автоматизований спам, але не є CAPTCHA і не гарантують блокування всіх ботів.

Якщо ключ форми не налаштований — `404`. Прострочений або вже використаний `_jforms_token` повертає `419`; перезавантажте форму.

## 6. Валідація і збереження у власному контролері

Для форми, якою керує ваш контролер, викликайте `submitDefinition()`. Назва форми й правила мають залишатися довіреними серверними значеннями:

```php
$result = $jForms->submitDefinition(
    'appointment',
    'Запит на прийом',
    $request->all(),
    [
        'phone' => ['required', 'string', 'max:40'],
        'email' => ['nullable', 'email:rfc', 'max:190'],
    ],
    (string) $request->ip(),
    [
        'honeypot' => 'website',
        'rate_limit' => ['attempts' => 5, 'decay_seconds' => 600],
        'success_message' => 'Дякуємо! Ми скоро з вами зв’яжемося.',
    ]
);

return response()->json(['ok' => true] + $result, 201);
```

Зареєструйте POST-маршрут контролера в middleware-групі `web`. Такий спосіб використовує ту саму валідацію, honeypot, ліміт і JSON-збереження.

## 7. Перегляд відповідей

Відкрийте в менеджері **«Відповіді форм»**. Виберіть форму, перегляньте її відправлення, відкрийте окрему відповідь або видаліть запис. Якщо встановлено Evo UI, jForms використовує тему менеджера Evo UI. Без Evo UI працює вбудований Blade-інтерфейс.

## Усунення типових проблем

- **Модуль повідомляє, що таблиці немає:** з каталогу сайту `core/` виконайте `php artisan migrate`, підключившись до тієї самої бази, що використовує сайт.
- **Ключ форми повертає 404:** перевірте наявність ключа у `forms` файлу `core/custom/config/jevo/jforms.php`; якщо ввімкнений кеш конфігурації, очистіть його.
- **Запит повертає 419:** перевірте CSRF-токен і строк дії `_jforms_token`; оновіть сторінку та переконайтеся, що POST-маршрут працює в middleware `web`.
- **Після оновлення пакета старий вигляд модуля:** з каталогу `core/` виконайте `php artisan view:clear`.

