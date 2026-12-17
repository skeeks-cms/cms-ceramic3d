<?php
/**
 * Синхронизация, сопоставление и ключ API на локальном стенде, в транзакции,
 * которая откатывается. Ceramic3D не вызывается: галерея и картинки подменены.
 *
 *   CERAMIC3D_STAND=local TEST_SITE_ID=6 TEST_CONTENT_ID=<товары> php tests/sync-stand.php
 *
 * Файлы, записанные в хранилище, удаляются с диска в конце.
 */
if (getenv('CERAMIC3D_STAND') !== 'local') {
    throw new RuntimeException('Set CERAMIC3D_STAND=local.');
}
require __DIR__.'/support/app.php';

use skeeks\cms\ceramic3d\Ceramic3dComponent;
use skeeks\cms\ceramic3d\client\GalleryApiException;
use skeeks\cms\ceramic3d\client\GalleryClient;
use skeeks\cms\ceramic3d\models\Ceramic3dExcluded;
use skeeks\cms\ceramic3d\models\Ceramic3dProject;
use skeeks\cms\ceramic3d\models\Ceramic3dProjectItem;
use skeeks\cms\ceramic3d\models\Ceramic3dProjectMedia;
use skeeks\cms\ceramic3d\models\Ceramic3dSyncState;
use skeeks\cms\ceramic3d\sync\GallerySync;
use skeeks\cms\ceramic3d\sync\MediaFetcher;
use skeeks\cms\ceramic3d\sync\MediaMissingException;
use skeeks\cms\ceramic3d\sync\ProductMatcher;
use skeeks\cms\models\CmsContent;
use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsStorageFile;
use skeeks\cms\models\CmsTree;
use skeeks\cms\shop\models\ShopCmsContentElement;
use skeeks\cms\shop\models\ShopProduct;

/** Галерея в памяти. */
class FakeGalleryClient extends GalleryClient
{
    public $gallery = [];   // gallery id => [item, detail project, panos, photos, items]
    public $calls = [];

    public function news(?string $afterRevision = null, int $limit = self::NEWS_LIMIT): array
    {
        $this->calls[] = 'news:'.$afterRevision;
        $items = [];
        $last = $afterRevision;
        foreach ($this->gallery as $g) {
            if ($afterRevision === null || strcmp($g['item']['revision'], $afterRevision) > 0) {
                $items[] = $g['item'];
            }
        }
        usort($items, function ($a, $b) { return strcmp($a['revision'], $b['revision']); });
        $items = array_slice($items, 0, $limit);
        if ($items) {
            $last = end($items)['revision'];
        }
        return ['items' => $items, 'last_revision' => $last ?: '00000000-0000-0000-0000-000000000000'];
    }

    public function galleryProject(string $galleryId): array
    {
        $g = $this->gallery[$galleryId];
        return $g['item'] + ['project' => $g['project']];
    }

    public function panos(string $projectId): array { return $this->byProject($projectId)['panos']; }
    public function photos(string $projectId): array { return $this->byProject($projectId)['photos']; }
    public function projectItems(string $projectId): array { return $this->byProject($projectId)['items']; }
    public function roomTypes(): array { return ['bathroom' => 'Ванная комната', 'kitchen' => 'Кухня']; }

    private function byProject(string $projectId): array
    {
        foreach ($this->gallery as $g) {
            if ($g['item']['project_id'] === $projectId) {
                return $g;
            }
        }
        throw new GalleryApiException('no project');
    }
}

/** Картинки: маленький JPEG вместо скачивания; 404 для адресов с «missing». */
class FakeMediaFetcher extends MediaFetcher
{
    public $stored = [];
    public $etags = [];

    public function etag(string $url): ?string
    {
        return $this->etags[$url] ?? 'v1';
    }

    public function store(string $url, int $siteId, string $name): array
    {
        if (strpos($url, 'missing') !== false) {
            throw new MediaMissingException('Картинки нет у Ceramic3D: '.$url);
        }
        $path = Yii::getAlias('@runtime/ceramic3d-test-'.bin2hex(random_bytes(6)).'.jpg');
        $im = imagecreatetruecolor(8, 4);
        imagejpeg($im, $path);
        imagedestroy($im);
        $file = Yii::$app->storage->upload($path, ['cms_site_id' => $siteId]);
        $this->stored[] = $file;
        return ['file' => $file, 'etag' => $this->etags[$url] ?? 'v1'];
    }
}

function uuid(int $n): string { return sprintf('%08x-0000-4000-8000-%012x', $n, $n); }
function rev(int $n): string { return sprintf('00010000-0000-0000-0000-%012d', $n); }
function galleryRow(int $n, string $status, int $revision, string $name, array $items, bool $exportable = false, bool $missingPhotos = false): array
{
    $base = 'https://presales.storage.yandexcloud.net/'.uuid(1000 + $n);
    return [
        'item' => ['id' => uuid($n), 'status' => $status, 'number' => sprintf('%05d', 900 + $n), 'project_id' => uuid(1000 + $n), 'revision' => rev($revision), 'exportable' => $exportable],
        'project' => ['id' => uuid(1000 + $n), 'name' => $name, 'room_type' => 'bathroom', 'preview_url' => $missingPhotos ? $base.'/missing-preview.jpg' : $base.'/photo/auto/5.jpg'],
        'panos' => [['pano_large_url' => $base.'/pano/1.jpg', 'pano_medium_url' => $base.'/pano/1_middle.jpg', 'pano_small_url' => '', 'preview_url' => '', 'meta' => ['pitch_yaw' => ['pitch' => 1.5, 'yaw' => 18.8]]]],
        'photos' => [
            ['url' => $base.($missingPhotos ? '/missing-4.jpg' : '/photo/auto/4.jpg'), 'kind' => 'auto', 'hidden' => false, 'selected_for_preview' => false],
            ['url' => $base.'/photo/auto/5.jpg', 'kind' => 'auto', 'hidden' => false, 'selected_for_preview' => !$missingPhotos],
            ['url' => $base.'/photo/auto/6.jpg', 'kind' => 'auto', 'hidden' => true, 'selected_for_preview' => false],
        ],
        'items' => $items,
    ];
}
function itemRow(int $n, string $sku, ?string $manufacturer, int $count): array
{
    return ['id' => uuid(5000 + $n), 'preview_url' => 'https://update.ceramic3d.ru/x?guid='.$n, 'name' => 'Позиция '.$n, 'vendor_code' => $sku, 'area' => 0.0, 'collection_name' => $manufacturer ? 'Коллекция' : null, 'manufacturer_name' => $manufacturer, 'count' => $count];
}

$fetcher = new FakeMediaFetcher();
$tx = Yii::$app->db->beginTransaction();
try {
    // --- Ключ API: шифрование, отпечаток, смена ключа шифрования ---------------
    $c = new Ceramic3dComponent(['fallbackKeySource' => 'site-cookie-key-1']);
    $c->api_key = 'test-key-1234567890';
    check($c->validate(['api_key']), 'key validates');
    check($c->api_key_encrypted && strpos($c->api_key_encrypted, 'test-key') === false, 'key stored encrypted');
    check($c->getKeyState() === Ceramic3dComponent::KEY_STATE_OK && $c->apiKey() === 'test-key-1234567890', 'key decrypts');
    check(strpos(json_encode($c->toArray()), 'test-key-1234567890') === false, 'plain key not in attributes');
    check($c->api_key === '', 'form field always empty');
    $other = new Ceramic3dComponent(['fallbackKeySource' => 'site-cookie-key-2']);
    $other->api_key_encrypted = $c->api_key_encrypted;
    check($other->getKeyState() === Ceramic3dComponent::KEY_STATE_REENTER, 'changed cookie key: re-enter');
    try { $other->apiKey(); check(false, 'apiKey must throw'); } catch (RuntimeException $e) { check(strpos($e->getMessage(), 'ввести заново') !== false && strpos($e->getMessage(), 'test-key') === false, 're-enter message without key'); }
    $unsafe = new Ceramic3dComponent(['fallbackKeySource' => 'skeeks']);
    $unsafe->api_key = 'test-key-1234567890';
    check(!$unsafe->validate(['api_key']) && $unsafe->getKeyState() !== Ceramic3dComponent::KEY_STATE_OK && strpos($unsafe->getFirstError('api_key'), 'ключ шифрования') !== false, 'default cookie key refused');
    $own = new Ceramic3dComponent(['secretKey' => 'own-secret', 'fallbackKeySource' => 'skeeks']);
    $own->api_key = 'test-key-1234567890';
    check($own->validate(['api_key']) && $own->apiKey() === 'test-key-1234567890', 'own secretKey works');
    $keep = clone $own; $keep->api_key = '';
    check($keep->validate(['api_key']) && $keep->api_key_encrypted === $own->api_key_encrypted, 'empty field keeps the key');

    $bare = new Ceramic3dComponent();
    check($bare->getKeyState() === Yii::$app->ceramic3d->getKeyState(), 'settings page instance (new) inherits the encryption key of the app component');

    // --- Количество на проект: штуки → м² → целые упаковки -------------------
    $q = \skeeks\cms\ceramic3d\helpers\TileQuantity::calc(46, '055', 1.44, ['778' => 1.44, '796' => 0.36]);
    check($q && abs($q['need'] - 16.56) < 1e-6 && $q['packs'] === 12 && abs($q['base'] - 17.28) < 1e-6, 'pieces to m2, rounded up to packs');
    $q = \skeeks\cms\ceramic3d\helpers\TileQuantity::calc(4, '055', 1.44, ['778' => 1.44, '796' => 0.36]);
    check($q && $q['packs'] === 1 && abs($q['base'] - 1.44) < 1e-6, 'exact pack is not rounded up');
    check(\skeeks\cms\ceramic3d\helpers\TileQuantity::calc(27, '055', 1.44, ['778' => 1.44]) === null, 'no piece ratio: cannot count');
    $q = \skeeks\cms\ceramic3d\helpers\TileQuantity::calc(10, '796', 4, []);
    check($q && abs($q['base'] - 12) < 1e-6 && $q['packs'] === null, 'sold by pieces: rounded to the sale step');

    // --- Клиент: только галерея, ключ в заголовке, запрос GET без тела ---------
    $client = new GalleryClient(['apiKey' => 'k-123456789']);
    $request = $client->createRequest('/gallery-project/news', ['limit' => 100, 'after_revision' => rev(5)]);
    check($request->getMethod() === 'GET' && strpos($request->getFullUrl(), 'after_revision='.rev(5)) !== false && $request->getContent() === null, 'news request: GET, cursor in URL');
    check($request->getHeaders()->get('X-Api-Key') === 'k-123456789', 'key in header');
    foreach (['/client', '/deal/news', '/project-specification', '/gallery-project', '/../client'] as $path) {
        try { $client->createRequest($path); check(false, 'path must be refused: '.$path); } catch (GalleryApiException $e) { check(strpos($e->getMessage(), 'k-123456789') === false, 'refused '.$path); }
    }

    // --- Сайт: вид контента, раздел, товары -----------------------------------
    $content = new CmsContent(['name' => 'Тест проекты', 'code' => 'c3d-test-'.bin2hex(random_bytes(3))]);
    check($content->save(), 'content');
    $root = CmsTree::find()->andWhere(['cms_site_id' => $site->id, 'level' => 0])->one();
    $tree = new CmsTree(['name' => 'Тест проекты', 'code' => 'c3d-test-'.bin2hex(random_bytes(3))]);
    check($tree->appendTo($root)->save(), 'tree');
    $productContent = CmsContent::findOne((int)getenv('TEST_CONTENT_ID'));
    check($productContent, 'TEST_CONTENT_ID');
    $productTree = ShopCmsContentElement::find()->select('tree_id')->andWhere(['content_id' => $productContent->id, 'cms_site_id' => $site->id])->andWhere(['not', ['tree_id' => null]])->scalar();
    $products = [];
    foreach ([['SKU-A', 'Y'], ['SKU-A', 'Y'], ['SKU-B', 'Y'], ['SKU-M', 'Y']] as $i => [$sku, $active]) {
        $e = new ShopCmsContentElement(['content_id' => $productContent->id, 'cms_site_id' => $site->id, 'tree_id' => $productTree ?: null, 'name' => 'C3D тест '.$i, 'active' => $active]);
        check($e->save(), 'product element '.$i.json_encode($e->errors));
        $p = new ShopProduct(['id' => $e->id, 'brand_sku' => $sku.'-'.$content->code]);
        check($p->save(), 'product '.$i.json_encode($p->errors));
        $products[] = $p;
    }
    $sku = function ($s) use ($content) { return $s.'-'.$content->code; };

    $settings = Yii::$app->ceramic3d->forSite($site);
    $settings->cms_content_id = $content->id;
    $settings->cms_tree_id = $tree->id;
    $settings->is_import_exportable = 0;
    $settings->api_key_fingerprint = 'fp-test';
    Ceramic3dSyncState::deleteAll(['cms_site_id' => $site->id]);

    $gallery = new FakeGalleryClient(['apiKey' => 'x']);
    $items = [itemRow(1, $sku('SKU-A'), 'Alma', 27), itemRow(2, $sku('SKU-B'), 'Primavera', 46), itemRow(3, '$c3d8706', null, 1), itemRow(4, $sku('SKU-Z'), 'Equipe', 5), itemRow(1, $sku('SKU-A'), 'Alma', 3)];
    $gallery->gallery[uuid(1)] = galleryRow(1, 'published', 1, 'Альма', $items);
    $gallery->gallery[uuid(2)] = galleryRow(2, 'pending', 2, 'Черновик', []);
    $gallery->gallery[uuid(3)] = galleryRow(3, 'pending', 3, 'Для выгрузки', [itemRow(9, $sku('SKU-B'), 'Primavera', 2)], true, true);

    // --- Первая загрузка ------------------------------------------------------
    $sync = new GallerySync($settings, $site, $gallery, null, $fetcher);
    check($sync->run(5) === true, 'run complete');
    $p1 = Ceramic3dProject::findOne(['cms_site_id' => $site->id, 'gallery_id' => uuid(1)]);
    check($p1 && $p1->element && $p1->element->active === 'Y' && $p1->element->name === 'Альма' && (int)$p1->element->tree_id === (int)$tree->id, 'published project created');
    check($p1->room_type_name === 'Ванная комната' && $p1->number === '00901' && $p1->revision === rev(1), 'project fields');
    check(!Ceramic3dProject::find()->andWhere(['gallery_id' => [uuid(2), uuid(3)], 'cms_site_id' => $site->id])->exists(), 'pending and exportable not imported by default');
    check($p1->element->image_id && count($p1->element->imageIds) === 2, 'cover and 2 visible photos (hidden skipped)');
    $pano = $p1->getPanos()->one();
    check($pano && $pano->storage_file_id && abs($pano->yaw - 18.8) < 0.001 && abs($pano->pitch - 1.5) < 0.001 && strpos($pano->source_url, '1_middle') !== false, 'medium pano with view angle');
    $rows = $p1->getItems()->indexBy('vendor_code')->all();
    check(count($rows) === 4 && (int)$rows[$sku('SKU-A')]->quantity === 30, 'items, duplicates summed');
    check((int)$rows[$sku('SKU-A')]->shop_product_id === (int)$products[0]->id && (int)$rows[$sku('SKU-A')]->match_count === 2, 'ambiguous SKU: first product, count 2');
    check((int)$rows[$sku('SKU-B')]->shop_product_id === (int)$products[2]->id && $rows[$sku('SKU-B')]->match_method === 'sku', 'matched by SKU');
    check(!$rows['$c3d8706']->shop_product_id && !$rows[$sku('SKU-Z')]->shop_product_id, 'library item and unknown SKU unmatched');
    $p1->refresh();
    check((int)$p1->items_total === 3 && (int)$p1->items_matched === 2, 'counters: materials only');
    $state = Ceramic3dSyncState::findOne(['cms_site_id' => $site->id]);
    check($state->last_revision === rev(3) && $state->key_fingerprint === 'fp-test' && $state->last_success_at, 'cursor committed');
    $filesBefore = count($fetcher->stored);

    // --- Повтор без изменений --------------------------------------------------
    $sync = new GallerySync($settings, $site, $gallery, null, $fetcher);
    $sync->run(5);
    check($sync->stats['received'] === 0 && count($fetcher->stored) === $filesBefore, 'no changes: nothing fetched');

    // --- Новая ревизия: название, правка на сайте, ручная привязка, картинки ----
    $p1->element->name = 'Альма — правка на сайте';
    check($p1->element->save(false, ['name']), 'manual rename');
    $itemB = Ceramic3dProjectItem::findOne(['ceramic3d_project_id' => $p1->id, 'vendor_code' => $sku('SKU-B')]);
    (new ProductMatcher())->bindManually($itemB, (string)$products[3]->id);
    $itemZ = Ceramic3dProjectItem::findOne(['ceramic3d_project_id' => $p1->id, 'vendor_code' => $sku('SKU-Z')]);
    (new ProductMatcher())->bindManually($itemZ, $sku('SKU-M'));
    try { (new ProductMatcher())->bindManually($itemZ, $sku('SKU-A')); check(false, 'ambiguous manual SKU must be refused'); } catch (InvalidArgumentException $e) { check(strpos($e->getMessage(), 'несколько') !== false, 'ambiguous manual SKU refused'); }
    $gallery->gallery[uuid(1)]['item']['revision'] = rev(10);
    $gallery->gallery[uuid(1)]['project']['name'] = 'Альма новая';
    $fetcher->etags[$gallery->gallery[uuid(1)]['panos'][0]['pano_medium_url']] = 'v2';
    $oldPanoFile = (int)$pano->storage_file_id;
    $sync = new GallerySync($settings, $site, $gallery, null, $fetcher);
    $sync->run(5);
    $p1 = Ceramic3dProject::findOne($p1->id);
    check($p1->element->name === 'Альма — правка на сайте' && $p1->source_name === 'Альма новая', 'site rename kept');
    check(count($fetcher->stored) === $filesBefore + 1, 'only changed pano downloaded again');
    check(!CmsStorageFile::find()->andWhere(['id' => $oldPanoFile])->exists(), 'replaced pano file deleted');
    $itemB->refresh(); $itemZ->refresh();
    check($itemB->match_method === 'manual' && (int)$itemB->shop_product_id === (int)$products[3]->id, 'manual binding kept');
    check((int)$itemZ->shop_product_id === (int)$products[3]->id, 'manual binding by SKU');
    (new ProductMatcher())->resetToAuto($itemB);
    $itemB->refresh();
    check($itemB->match_method === 'sku' && (int)$itemB->shop_product_id === (int)$products[2]->id, 'reset to SKU matching');

    // --- Снят с публикации и снова опубликован; ручное скрытие ---------------
    $gallery->gallery[uuid(1)]['item']['status'] = 'hidden';
    $gallery->gallery[uuid(1)]['item']['revision'] = rev(11);
    (new GallerySync($settings, $site, $gallery, null, $fetcher))->run(5);
    $p1 = Ceramic3dProject::findOne($p1->id);
    check($p1->element->active === 'N' && $p1->status === 'hidden' && $p1->getItems()->count() == 4, 'unpublished: hidden, data kept');
    $p1->is_hidden = 1;
    $p1->save(false);
    $gallery->gallery[uuid(1)]['item']['status'] = 'published';
    $gallery->gallery[uuid(1)]['item']['revision'] = rev(12);
    (new GallerySync($settings, $site, $gallery, null, $fetcher))->run(5);
    $p1 = Ceramic3dProject::findOne($p1->id);
    check($p1->status === 'published' && $p1->element->active === 'N', 'manually hidden stays hidden');
    $p1->is_hidden = 0;
    $p1->save(false);
    check(CmsContentElement::findOne($p1->id)->active === 'Y', 'unhide shows the project');

    // --- Витрина: «Эта плитка в проектах», «Плитка в проекте» ------------------
    $html = \skeeks\cms\ceramic3d\widgets\ProductProjectsWidget::widget(['productIds' => [$products[2]->id]]);
    check(strpos($html, $p1->element->url) !== false && strpos($html, 'c3d-card') !== false, 'product widget lists the project');
    check(\skeeks\cms\ceramic3d\widgets\ProductProjectsWidget::widget(['productIds' => [$products[1]->id]]) === '', 'no projects: empty widget');
    $html = \skeeks\cms\ceramic3d\widgets\ProjectTilesWidget::widget(['project' => $p1]);
    check(strpos($html, 'Плитка в проекте') !== false && strpos($html, 'C3D тест 2') !== false && strpos($html, 'Equipe') !== false, 'project tiles: matched products and the rest');

    // --- «Разрешён для выгрузки», картинки, которых нет у Ceramic3D -------------
    $settings->is_import_exportable = 1;
    $gallery->gallery[uuid(3)]['item']['revision'] = rev(13);
    (new GallerySync($settings, $site, $gallery, null, $fetcher))->run(5);
    $p3 = Ceramic3dProject::findOne(['cms_site_id' => $site->id, 'gallery_id' => uuid(3)]);
    check($p3 && $p3->element->active === 'Y', 'exportable imported when enabled');
    check($p3->element->image_id && count($p3->element->imageIds) === 1, 'missing photos skipped, cover from first photo');

    // --- Удаление на сайте: не возвращается ------------------------------------
    $p3->element->delete();
    check(!Ceramic3dProject::findOne($p3->id) && Ceramic3dExcluded::find()->andWhere(['cms_site_id' => $site->id, 'gallery_id' => uuid(3)])->exists(), 'deleted project excluded');
    $gallery->gallery[uuid(3)]['item']['revision'] = rev(14);
    $sync = new GallerySync($settings, $site, $gallery, null, $fetcher);
    $sync->run(5);
    check($sync->stats['excluded'] === 1 && !Ceramic3dProject::find()->andWhere(['cms_site_id' => $site->id, 'gallery_id' => uuid(3)])->exists(), 'excluded not reimported');

    // --- Курсор: устаревший ответ не применяется; смена ключа -------------------
    $sync = new class($settings, $site, $gallery, null, $fetcher) extends GallerySync {
        public function commit(?string $expected, string $next, string $fp) { $this->commitCursor($expected, $next, $fp); }
    };
    try { $sync->commit(rev(1), rev(99), 'fp-test'); check(false, 'stale cursor must be refused'); } catch (RuntimeException $e) { check(strpos($e->getMessage(), 'другой запуск') !== false, 'stale cursor refused'); }
    $settings->api_key_fingerprint = 'fp-other';
    $gallery->calls = [];
    (new GallerySync($settings, $site, $gallery, null, $fetcher))->run(5);
    check($gallery->calls[0] === 'news:', 'key change: gallery read from the start');
    check(Ceramic3dProject::find()->andWhere(['cms_site_id' => $site->id, 'gallery_id' => uuid(1)])->exists(), 'projects kept after key change');

    echo "OK: {$checks} checks\n";
} finally {
    foreach ($fetcher->stored as $file) {
        try { $file->delete(); } catch (Throwable $e) {}
    }
    $tx->rollBack();
}
