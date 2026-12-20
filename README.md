# МАЭСС — новый сайт (демо)

Демо-версия нового сайта Международной ассоциации экспертов по сейсмостойкому
строительству (iaeee.kg). Все данные взяты с текущего сайта и лежат в одном
файле — `src/shared/api/mock.ts`. Бэкенда пока нет.

## Запуск

```bash
npm install
npm run dev            # http://localhost:3000
```

Для показа лучше собрать production-версию — она быстрее:

```bash
npm run build
npm start              # http://localhost:3000
```

Проверки: `npm run typecheck`, `npm run lint`, `npm run lint:fsd` (steiger),
`npm run format`.

## Публикация на GitHub Pages

Демо опубликовано на https://seitek2002.github.io/iaeee/. Чтобы выложить
свежую версию, закоммитьте изменения и выполните:

```bash
npm run deploy
```

Скрипт `scripts/deploy-pages.mjs` собирает статическую версию (`output:
"export"`, basePath `/iaeee`), добавляет `.nojekyll` и пушит папку `out/` в
ветку `gh-pages`. GitHub Pages обновляется через минуту-две. Обычные `npm run
dev` и `npm run build` работают без префикса `/iaeee`.

## Публикация на хостинге iaeee.kg

Домен и хостинг — hoster.kg (nginx + PHP 7.4). Node.js на сервере не нужен:
сайт заливается как готовые файлы.

```bash
npm run build:hosting
```

Скрипт `scripts/build-hosting.mjs` собирает статическую версию без префикса,
включает формы, кладёт обработчик `server/send.php` в `out/api/` и проверяет,
что все ссылки на `/uploads`, `/images` и `/_next` ведут на существующие
файлы. Содержимое `out/` целиком заливается в корневую папку сайта (по FTP,
например FileZilla, или через файловый менеджер панели хостинга). В корне не
должно остаться `index.php` от WordPress: иначе сервер отдаст его вместо
`index.html`.

Формы шлют JSON в `/api/send.php`, тот отправляет письмо через `mail()` на
адрес из `MAIL_TO` (сейчас seismokg@mail.ru). Отправитель — noreply@iaeee.kg
(SPF домена разрешает отправку с сервера сайта), адрес человека — в
Reply-To. Есть ограничение: 5 писем с одного IP за 10 минут. Без
`NEXT_PUBLIC_FORM_ENDPOINT` (dev, GitHub Pages) сайт работает в демо-режиме:
формы имитируют отправку, на страницах видны пометки «демо».

После первой заливки отправьте тестовую заявку и проверьте папку «Спам» в
почте: если письма туда попадают или не приходят совсем, хостинг не даёт
отправлять через `mail()`, и `send.php` нужно перевести на SMTP-ящик домена.

### Автоматическая выкладка

`.github/workflows/deploy.yml` на каждый пуш и пулл-реквест запускает
проверки (Prettier, ESLint, TypeScript, Steiger) и `npm run build:hosting`.
После пуша в `main` он заливает `out/` на хостинг по FTP, только изменившиеся
файлы. Нужны секреты репозитория `FTP_USERNAME` и `FTP_PASSWORD`: это
FTP-пользователь, созданный в панели хостинга, с домашней папкой
`/www/iaeee.kg`. Пока секретов нет, выкладка пропускается. FTPS на хостинге
не работает, поэтому используется обычный FTP. Ход выкладки виден во вкладке
Actions на GitHub.

## Сайт конференции (бывший icee.kg)

Раздел `/conference` — сайт Международной конференции по сейсмостойкому
строительству (VI ICEE, 22–28 июня 2026). У него своя шапка, подвал и дизайн:
ультрамарин Иссык-Куля, абрикосовый акцент, шрифты Unbounded и Golos Text,
фирменный образ — профиль маршрута Бишкек → Иссык-Куль с днями конференции.

- Две языковые версии: `/conference/...` (русская) и `/conference/en/...`
  (английская), переключатель RU/EN ведёт на ту же страницу.
- Страницы: главная, программа (дни, сессии, 49 докладов, поиск и фильтр по
  стране), участие (шаги, даты, взносы, реквизиты, требования к статьям,
  отели, форма регистрации), награды МАЭСС, архив конференций I–VI.
- Статус конференции считается по датам: после 28 июня 2026 сайт показывает
  её как состоявшуюся, форма регистрации работает в демо-режиме.
- Данные — в том же `src/shared/api/mock.ts` (блок «Конференция»), собраны с
  icee.kg, информационных сообщений и финальной программы (PDF).
- Маршруты разнесены по группам: `app/(site)` — сайт ассоциации,
  `app/(conference)` — сайт конференции; каркасы лежат в `src/app`.

## Стек

Next.js 16 (App Router, Turbopack, React Compiler в проде) · React 19 ·
TypeScript · Tailwind CSS 4 · Zustand 5 · Feature-Sliced Design — по образцу
проекта imbir-nextjs.

## Структура

```
app/                 роутинг Next: только page/layout/not-found, тонкие обёртки
pages/README.md      пустая заглушка, чтобы Next не принял src/pages за Pages Router
public/uploads/      PDF и DOCX, перенесённые со старых сайтов
server/send.php      обработчик форм для хостинга (PHP 7.4)
scripts/             сборки для GitHub Pages и для хостинга
src/
  app/               globals.css (дизайн-токены), providers.tsx
  pages/             страницы: home, about, news, news-details, vestnik,
                     vestnik-issue, services, members, membership, documents,
                     contacts, not-found
  widgets/           header, footer, chronicle, vestnik-spotlight,
                     news-gallery, membership-cta
  features/          global-search, news-filter, article-search,
                     contact-request, membership-application, photo-viewer,
                     newsletter-subscribe, program-filter,
                     conference-registration
  entities/          news-item, issue, person, member
  shared/
    api/             mock.ts (все данные), types.ts, функции getX(),
                     submitForm() — отправка форм
    config/          маршруты, навигация, контакты, IS_DEMO
    lib/             cn, форматирование дат, склонения
    ui/              кит: кнопки, поля, диалог, тосты, сейсмограмма, обложка…
```

Компоненты получают данные только через асинхронные функции из `shared/api`
(`getNews`, `getIssues`, `getMembers`…). Когда появится CMS или REST API,
меняются эти функции, а не страницы.

## Состояние (Zustand)

| Стор | Что хранит |
|---|---|
| `features/global-search` | открыт ли поиск (Ctrl/⌘+K, «/»), запрос |
| `features/news-filter` | рубрика и поиск в новостях — сохраняются при возврате из новости |
| `features/article-search` | поиск по статьям «Вестника», раскрытые выпуски |
| `features/contact-request` | черновик обращения (sessionStorage), тема подставляется со страницы услуг |
| `features/membership-application` | чек-лист документов и заявка (localStorage) |
| `features/photo-viewer` | полноэкранный просмотр фото |
| `features/program-filter` | день программы, поиск по докладам, фильтр по стране |
| `features/conference-registration` | черновик регистрации на конференцию (localStorage) |
| `widgets/header` | мобильное меню |
| `shared/ui/toast` | уведомления |

## Дизайн

- Палитра — инженерная: светлая «чертёжная плёнка» `#F2F3EF`, тёмный «петроль»
  `#10262F`, сталь `#56676C`, янтарь `#E9B10F` (точечно: сильная фаза
  сейсмограммы, активные состояния).
- Шрифты: Geologica (заголовки и интерфейс, ось заострённости SHRP) и Spectral
  (длинный текст, статьи журнала).
- Фирменный элемент — сейсмограмма в первом экране с отметками волн P и S;
  паспорт ассоциации свёрстан как штамп чертежа.

## Что важно знать про демо

- В демо-режиме (dev, GitHub Pages) формы ничего не отправляют, а только
  показывают уведомление. В сборке для хостинга они отправляют письма
  (см. выше). Чек-лист и черновики сохраняются в браузере.
- PDF и DOCX перенесены со старых WordPress-сайтов (iaeee.kg и icee.kg) в
  `public/uploads` с теми же путями, что были в `wp-content/uploads`.
  Файлы icee.kg лежат в `public/uploads/icee`. 9 статей «Вестника» остались
  без PDF: на старом сайте их файлы не были загружены (ссылки отдавали 404).
- Фото оптимизированы и лежат в `public/images`.
