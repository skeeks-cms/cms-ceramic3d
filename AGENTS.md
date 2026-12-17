# skeeks/cms-ceramic3d — правила для агентов

Решение платформы «Готовые проекты Ceramic3D». План и решения владельца —
`platform-plan/shop/ceramic3d.md`; общие договоры кода — умение
`skeeks-cms-package-development`. Этот файл — устройство самого пакета.

## Границы

- Пакет не меняет другие пакеты (решение владельца 17.12.2026): всё, что нужно
  от `cms`, `cms-shop`, `cms-job`, `cms-agent`, `cms-backend`, подключается
  конфигурацией, событиями классов (`Bootstrap`) и путями темы.
- К API Ceramic3D — только чтение галереи: `client\GalleryClient::ALLOWED_PATHS`
  (только GET). Клиенты, сделки, спецификации и любая запись запрещены: ключ
  широкий и открывает персональные данные покупателей салона.
- Ключ API не попадает в payload заданий, курсор, журналы, тексты ошибок,
  `fields()`/`toArray()` и форму (поле пароля всегда пустое).

## Устройство

| Что | Где |
|---|---|
| Настройки сайта, ключ API и его шифрование | `Ceramic3dComponent` (`Yii::$app->ceramic3d`, `forSite()` для заданий) |
| Подготовка сайта (вид контента, раздел) | `Installer` |
| HTTP к Ceramic3D | `client\GalleryClient` |
| Загрузка галереи | `sync\GallerySync` (курсор `ceramic3d_sync_state`, применённая ревизия `ceramic3d_project.revision`) |
| Картинки | `sync\MediaFetcher` (только https-хранилища Ceramic3D, проверка картинки, лимит размера; 403/404 — `MediaMissingException`, проект грузится без картинки) |
| Сопоставление с товарами | `sync\ProductMatcher` (только `shop_product.brand_sku` того же сайта; ручная привязка не трогается) |
| Задание и расписание | `jobs\SyncJobHandler` (`ceramic3d.sync`, канал `ceramic3d`, расписание раз в час) |
| Исключение удалённых, пути шаблонов | `Bootstrap` |
| Админка | `controllers\AdminProjectController` (`/~sx/ceramic3d/admin-project`) |
| Витрина | `views/front/modules/cms/...`, `widgets\ProjectTilesWidget`, `widgets\ProductProjectsWidget` |

Таблицы — одна миграция `m261217_120000__create_tables__ceramic3d`:
`ceramic3d_project` (id = id элемента, каскад), `ceramic3d_project_media`
(обложка, рендеры, панорамы; ETag источника), `ceramic3d_project_item`,
`ceramic3d_excluded`, `ceramic3d_sync_state`.

## Правила синхронизации

- HTTP и скачивание картинок — вне транзакций; проект пишется в своей
  транзакции вместе с ревизией; курсор страницы — отдельной транзакцией под
  `FOR UPDATE`, только если его не сдвинул другой запуск.
- На сайт попадают `published` (и `exportable`, если включено). Проект,
  ставший не видимым, скрывается (`active = N`), данные остаются.
- Название, изменённое на сайте (отличается от `source_name`), не затирается.
- Обложка и рендеры принадлежат элементу (`image_id`, `imageIds`): заменённые
  файлы удаляет CMS. Файлы панорам удаляет пакет (замена, пропажа, удаление
  проекта).
- Смена ключа API (отпечаток) — чтение галереи с начала, проекты остаются.
- Удалённый элемент проекта запоминается в `ceramic3d_excluded` и не возвращается.

## Проверка на стенде

Стенд — локальный skeeks.com (`http://localhost:8080`), пакет ставится как
локальный path-пакет в `composer-fast.json` стенда. Скрипты:

```bash
CERAMIC3D_STAND=local TEST_SITE_ID=6 TEST_CONTENT_ID=7 php tests/sync-stand.php      # синхронизация, сопоставление, ключ, виджеты (откат)
CERAMIC3D_STAND=local php tests/migrations-repeat-db.php                             # миграция: прерывания, повтор, откат (отдельная БД)
<ключ> | CERAMIC3D_STAND=local TEST_SITE_ID=6 php tests/stand-setup.php             # подготовить сайт и сохранить ключ (ключ — только stdin)
CERAMIC3D_STAND=local TEST_SITE_ID=6 TEST_CONTENT_ID=7 php tests/stand-products.php  # тестовые товары с артикулами пилота
```

Команды, которые пишут в хранилище от root, оставляют каталоги `uploads`
с правами 755: превью картинок на стенде тогда отвечают 500 (php-fpm —
`www-data`). Запускать от `www-data` или дать права на созданные каталоги.
