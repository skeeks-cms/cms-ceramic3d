<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\sync;

use skeeks\cms\ceramic3d\Ceramic3dComponent;
use skeeks\cms\ceramic3d\client\GalleryApiException;
use skeeks\cms\ceramic3d\client\GalleryClient;
use skeeks\cms\ceramic3d\models\Ceramic3dExcluded;
use skeeks\cms\ceramic3d\models\Ceramic3dProject;
use skeeks\cms\ceramic3d\models\Ceramic3dProjectItem;
use skeeks\cms\ceramic3d\models\Ceramic3dProjectMedia;
use skeeks\cms\ceramic3d\models\Ceramic3dSyncState;
use skeeks\cms\job\contracts\JobReporterInterface;
use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsSite;
use skeeks\cms\models\CmsStorageFile;

/**
 * Загрузка проектов галереи Ceramic3D на сайт.
 *
 * Читает изменения `/gallery-project/news` после сохранённого курсора.
 * HTTP-запросы и скачивание картинок — вне транзакций. Каждый проект
 * записывается в своей транзакции вместе с применённой ревизией
 * (`ceramic3d_project.revision` — подтверждение применения); курсор страницы
 * сдвигается отдельной транзакцией под блокировкой строки курсора и только
 * если его не сдвинул другой запуск. Повтор страницы после сбоя безопасен:
 * проект с той же ревизией пропускается.
 *
 * На сайт попадают опубликованные проекты (и «разрешён для выгрузки», если
 * включено в настройках). Снятый с публикации проект скрывается, его данные
 * остаются. Удалённые вручную (ceramic3d_excluded) не возвращаются, скрытые
 * вручную не показываются. Название, исправленное на сайте, не затирается.
 */
class GallerySync
{
    /** @var Ceramic3dComponent */
    protected $settings;
    /** @var CmsSite */
    protected $site;
    /** @var GalleryClient */
    protected $client;
    /** @var MediaFetcher */
    protected $media;
    /** @var JobReporterInterface|null */
    protected $reporter;
    /** @var ProductMatcher */
    protected $matcher;

    /** @var array|null value => название помещения */
    protected $roomTypes;

    /** @var array счётчики запуска */
    public $stats = ['pages' => 0, 'received' => 0, 'created' => 0, 'updated' => 0, 'hidden' => 0, 'skipped' => 0, 'excluded' => 0, 'errors' => 0];

    public function __construct(Ceramic3dComponent $settings, CmsSite $site, GalleryClient $client, ?JobReporterInterface $reporter = null, ?MediaFetcher $media = null)
    {
        $this->settings = $settings;
        $this->site = $site;
        $this->client = $client;
        $this->reporter = $reporter;
        $this->media = $media ?: new MediaFetcher();
        $this->matcher = new ProductMatcher();
    }

    /**
     * Прочитать изменения галереи.
     *
     * @param int $maxPages сколько страниц за запуск (по 100 проектов)
     * @return bool true — изменения прочитаны до конца
     */
    public function run(int $maxPages = 20): bool
    {
        if (!$this->settings->cms_content_id || !$this->settings->cms_tree_id) {
            throw new \RuntimeException('В настройках решения не выбраны вид контента и раздел сайта для проектов.');
        }
        $fingerprint = (string)$this->settings->api_key_fingerprint;
        $this->resetCursorOnKeyChange($fingerprint);

        $complete = false;
        for ($page = 0; $page < $maxPages; $page++) {
            $state = Ceramic3dSyncState::forSite((int)$this->site->id);
            $state->refresh();
            $cursor = $state->last_revision;
            $this->stage('receive', 'Чтение изменений галереи Ceramic3D'.($this->stats['pages'] ? ' (страница '.($this->stats['pages'] + 1).')' : ''));

            $news = $this->client->news($cursor);
            $this->stats['pages']++;
            $items = $news['items'];
            $this->stats['received'] += count($items);
            if ($this->reporter && $items) {
                $this->reporter->setTotal($this->stats['received']);
            }

            foreach ($items as $galleryItem) {
                if ($this->reporter) {
                    $this->reporter->heartbeat();
                    if ($this->reporter->isCancelled()) {
                        return false;
                    }
                }
                try {
                    $this->applyGalleryItem((array)$galleryItem);
                } catch (GalleryApiException $e) {
                    if ($e->isTemporary) {
                        throw $e; // курсор не сдвигается: страница будет прочитана снова
                    }
                    $this->itemError($galleryItem, $e->getMessage());
                    throw $e;
                } catch (\Throwable $e) {
                    $this->itemError($galleryItem, $e->getMessage());
                    throw $e;
                }
                if ($this->reporter) {
                    $this->reporter->advance();
                }
            }

            $this->commitCursor($cursor, $news['last_revision'], $fingerprint);
            if (!$items || $news['last_revision'] === $cursor) {
                $complete = true;
                break;
            }
        }

        $this->stage('match', 'Сопоставление позиций с товарами сайта');
        $match = $this->matcher->rematch((int)$this->site->id);
        $this->stats['match_changed'] = $match['changed'];

        if ($complete) {
            Ceramic3dSyncState::updateAll(['last_success_at' => time(), 'updated_at' => time()], ['cms_site_id' => (int)$this->site->id]);
        }

        return $complete;
    }

    /** Смена ключа API: другой салон — галерея читается с начала, проекты остаются. */
    protected function resetCursorOnKeyChange(string $fingerprint): void
    {
        $state = Ceramic3dSyncState::forSite((int)$this->site->id);
        if ((string)$state->key_fingerprint === $fingerprint) {
            return;
        }
        $tx = \Yii::$app->db->beginTransaction();
        try {
            $locked = Ceramic3dSyncState::lockForSite((int)$this->site->id);
            if ((string)$locked->key_fingerprint !== $fingerprint) {
                if ($locked->key_fingerprint !== null) {
                    $this->info('Ключ API сменился: галерея читается с начала.');
                }
                $locked->last_revision = null;
                $locked->key_fingerprint = $fingerprint;
                $locked->save(false);
            }
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
    }

    /** Сдвинуть курсор, только если он не изменился с начала чтения страницы. */
    protected function commitCursor(?string $expected, string $next, string $fingerprint): void
    {
        $tx = \Yii::$app->db->beginTransaction();
        try {
            $locked = Ceramic3dSyncState::lockForSite((int)$this->site->id);
            if ($locked->last_revision !== $expected || (string)$locked->key_fingerprint !== $fingerprint) {
                throw new \RuntimeException('Курсор галереи сдвинул другой запуск синхронизации: этот ответ устарел и не применён.');
            }
            $locked->last_revision = $next;
            $locked->save(false);
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
    }

    /**
     * Применить одну запись ленты изменений.
     */
    public function applyGalleryItem(array $g): void
    {
        foreach (['id', 'project_id', 'revision'] as $key) {
            if (!isset($g[$key]) || !is_string($g[$key])) {
                throw new GalleryApiException('В изменениях галереи нет поля '.$key.'.');
            }
            GalleryClient::assertUuid($g[$key]);
        }
        $status = (string)($g['status'] ?? '');
        if (!array_key_exists($status, Ceramic3dProject::statuses())) {
            throw new GalleryApiException('Неизвестный статус проекта галереи: '.$status);
        }
        $siteId = (int)$this->site->id;

        if (Ceramic3dExcluded::find()->andWhere(['cms_site_id' => $siteId, 'gallery_id' => $g['id']])->exists()) {
            $this->stats['excluded']++;
            $this->count('skipped');
            return;
        }

        $local = Ceramic3dProject::findOne(['cms_site_id' => $siteId, 'gallery_id' => $g['id']]);
        $visible = $this->isVisibleStatus($status, !empty($g['exportable']));

        if (!$local && !$visible) {
            $this->stats['skipped']++;
            $this->count('skipped');
            return;
        }
        if ($local && $local->revision === $g['revision']) {
            $this->stats['skipped']++;
            $this->count('skipped');
            return;
        }
        if ($local && !$visible) {
            $this->hideProject($local, $g);
            return;
        }

        $this->importProject($local, $g);
    }

    public function isVisibleStatus(string $status, bool $exportable): bool
    {
        return $status === Ceramic3dProject::STATUS_PUBLISHED || ($exportable && $this->settings->is_import_exportable);
    }

    /** Снят с публикации: скрыть на сайте, данные оставить. */
    protected function hideProject(Ceramic3dProject $local, array $g): void
    {
        $tx = \Yii::$app->db->beginTransaction();
        try {
            $locked = $this->lockProject((int)$local->id);
            if (!$locked || $locked->revision !== $local->revision) {
                throw new \RuntimeException('Проект изменил другой запуск синхронизации.');
            }
            $locked->status = (string)$g['status'];
            $locked->is_exportable = !empty($g['exportable']) ? 1 : 0;
            $locked->number = isset($g['number']) ? mb_substr((string)$g['number'], 0, 32) : $locked->number;
            $locked->revision = $g['revision'];
            $locked->synced_at = time();
            $locked->save(false);
            CmsContentElement::updateAll(['active' => 'N'], ['id' => (int)$locked->id]);
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
        $this->stats['hidden']++;
        $this->count('success');
        $this->info('Проект '.$this->label($g).' снят с публикации в Ceramic3D и скрыт на сайте.');
    }

    /** Новый или изменившийся проект: данные, картинки, состав. */
    protected function importProject(?Ceramic3dProject $local, array $g): void
    {
        $detail = $this->client->galleryProject($g['id']);
        $project = (array)$detail['project'];
        $projectId = $g['project_id'];
        $panos = $this->client->panos($projectId);
        $photos = $this->client->photos($projectId);
        $items = $this->client->projectItems($projectId);

        // Картинки — до транзакции.
        $desired = $this->desiredMedia($project, $photos, $panos);
        $existing = $local ? Ceramic3dProjectMedia::find()->andWhere(['ceramic3d_project_id' => (int)$local->id])->indexBy(function ($m) { return $m->kind.':'.$m->source_hash; })->all() : [];
        $name = $this->projectName($project, $g);
        [$prepared, $uploaded] = $this->prepareMedia($desired, $existing, $name);

        $tx = \Yii::$app->db->beginTransaction();
        $created = false;
        $orphanFiles = [];
        try {
            if ($local) {
                $locked = $this->lockProject((int)$local->id);
                if (!$locked || $locked->revision !== $local->revision) {
                    throw new \RuntimeException('Проект изменил другой запуск синхронизации.');
                }
                $model = $locked;
                $element = CmsContentElement::findOne((int)$model->id);
                if (!$element) {
                    throw new \RuntimeException('Элемент проекта не найден.');
                }
            } else {
                $created = true;
                $model = new Ceramic3dProject([
                    'cms_site_id' => (int)$this->site->id,
                    'gallery_id' => $g['id'],
                    'is_hidden' => 0,
                ]);
                $element = new CmsContentElement([
                    'content_id' => (int)$this->settings->cms_content_id,
                    'tree_id' => (int)$this->settings->cms_tree_id,
                    'cms_site_id' => (int)$this->site->id,
                ]);
            }

            // Название: не затирать исправленное на сайте.
            if ($created || (string)$element->name === (string)$model->source_name || (string)$element->name === '') {
                $element->name = $name;
            }
            $element->active = (!$model->is_hidden) ? 'Y' : 'N';

            // Обложка и рендеры принадлежат элементу: CMS удалит заменённые файлы сама.
            $coverId = null;
            $photoIds = [];
            foreach ($prepared as $row) {
                if ($row['kind'] === Ceramic3dProjectMedia::KIND_COVER) {
                    $coverId = $row['storage_file_id'];
                } elseif ($row['kind'] === Ceramic3dProjectMedia::KIND_PHOTO) {
                    $photoIds[] = $row['storage_file_id'];
                }
            }
            $element->image_id = $coverId;
            $element->imageIds = $photoIds;
            if (!$element->save()) {
                throw new \RuntimeException('Элемент проекта не сохранён: '.implode('; ', $element->getFirstErrors()));
            }

            $model->id = (int)$element->id;
            $model->project_id = $projectId;
            $model->number = isset($g['number']) ? mb_substr((string)$g['number'], 0, 32) : null;
            $model->status = (string)$g['status'];
            $model->is_exportable = !empty($g['exportable']) ? 1 : 0;
            $model->room_type = isset($project['room_type']) ? mb_substr((string)$project['room_type'], 0, 64) : null;
            $model->room_type_name = $model->room_type ? mb_substr($this->roomTypeName($model->room_type), 0, 255) : null;
            $model->source_name = mb_substr($name, 0, 255);
            $model->revision = $g['revision'];
            $model->synced_at = time();
            if (!$model->save(false)) {
                throw new \RuntimeException('Проект не сохранён.');
            }

            $orphanFiles = $this->writeMedia($model, $prepared, $existing);
            $this->writeItems($model, $items);

            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            foreach ($uploaded as $fileId) {
                $this->deleteStorageFile($fileId);
            }
            throw $e;
        }

        // Файлы панорам, которых больше нет в проекте, — после фиксации.
        foreach ($orphanFiles as $fileId) {
            $this->deleteStorageFile($fileId);
        }
        $this->matcher->rematch((int)$this->site->id, (int)$model->id);

        $this->stats[$created ? 'created' : 'updated']++;
        $this->count('success');
        $this->info(($created ? 'Добавлен проект ' : 'Обновлён проект ').$this->label($g).' «'.$name.'».');
    }

    /**
     * Какие картинки нужны: обложка, видимые рендеры, панорамы выбранного размера.
     *
     * @return array [kind, url, priority, pitch, yaw]
     */
    protected function desiredMedia(array $project, array $photos, array $panos): array
    {
        $result = [];
        $visiblePhotos = [];
        $coverUrl = null;
        foreach ($photos as $photo) {
            if (!empty($photo['hidden']) || empty($photo['url']) || !is_string($photo['url'])) {
                continue;
            }
            $visiblePhotos[] = $photo['url'];
            if (!empty($photo['selected_for_preview']) && $coverUrl === null) {
                $coverUrl = $photo['url'];
            }
        }
        if ($coverUrl === null && !empty($project['preview_url']) && is_string($project['preview_url'])) {
            $coverUrl = $project['preview_url'];
        }
        if ($coverUrl === null && $visiblePhotos) {
            $coverUrl = $visiblePhotos[0];
        }
        if ($coverUrl !== null) {
            $result[] = ['kind' => Ceramic3dProjectMedia::KIND_COVER, 'url' => $coverUrl, 'priority' => 0, 'pitch' => null, 'yaw' => null];
        }
        foreach (array_values(array_unique($visiblePhotos)) as $i => $url) {
            $result[] = ['kind' => Ceramic3dProjectMedia::KIND_PHOTO, 'url' => $url, 'priority' => $i, 'pitch' => null, 'yaw' => null];
        }
        $sizeKey = $this->settings->pano_size === Ceramic3dComponent::PANO_LARGE ? 'pano_large_url' : 'pano_medium_url';
        $i = 0;
        foreach ($panos as $pano) {
            $url = $pano[$sizeKey] ?? ($pano['pano_medium_url'] ?? null);
            if (!$url || !is_string($url)) {
                continue;
            }
            $pitchYaw = $pano['meta']['pitch_yaw'] ?? [];
            $result[] = [
                'kind' => Ceramic3dProjectMedia::KIND_PANO,
                'url' => $url,
                'priority' => $i++,
                'pitch' => isset($pitchYaw['pitch']) && is_numeric($pitchYaw['pitch']) ? (float)$pitchYaw['pitch'] : null,
                'yaw' => isset($pitchYaw['yaw']) && is_numeric($pitchYaw['yaw']) ? (float)$pitchYaw['yaw'] : null,
            ];
        }

        return $result;
    }

    /**
     * Скачать новые и изменившиеся картинки (вне транзакции).
     *
     * @return array [prepared rows, ids of newly uploaded files]
     */
    protected function prepareMedia(array $desired, array $existing, string $name): array
    {
        $prepared = [];
        $uploaded = [];
        $missing = [];
        try {
            foreach ($desired as $row) {
                $hash = Ceramic3dProjectMedia::hashUrl($row['url']);
                $key = $row['kind'].':'.$hash;
                /** @var Ceramic3dProjectMedia|null $old */
                $old = $existing[$key] ?? null;
                $fileId = null;
                $etag = null;
                if ($old && $old->storage_file_id && CmsStorageFile::find()->andWhere(['id' => (int)$old->storage_file_id])->exists()) {
                    $etag = $this->media->etag($row['url']);
                    if ($etag === null || $etag === $old->source_etag) {
                        $fileId = (int)$old->storage_file_id;
                        $etag = $old->source_etag;
                    }
                }
                if ($fileId === null) {
                    if ($this->reporter) {
                        $this->reporter->heartbeat();
                    }
                    try {
                        $stored = $this->media->store($row['url'], (int)$this->site->id, $name.' '.$row['kind'].' '.($row['priority'] + 1));
                    } catch (MediaMissingException $e) {
                        $missing[] = $row;
                        $this->warning($e->getMessage().' Проект загружен без неё.');
                        continue;
                    }
                    $fileId = (int)$stored['file']->id;
                    $etag = $stored['etag'];
                    $uploaded[] = $fileId;
                }
                $prepared[] = $row + ['source_hash' => $hash, 'source_etag' => $etag, 'storage_file_id' => $fileId];
            }

            // Обложки нет у Ceramic3D: обложкой становится первый скачанный рендер.
            $hasCover = false;
            foreach ($prepared as $row) {
                $hasCover = $hasCover || $row['kind'] === Ceramic3dProjectMedia::KIND_COVER;
            }
            if (!$hasCover) {
                foreach ($prepared as $row) {
                    if ($row['kind'] !== Ceramic3dProjectMedia::KIND_PHOTO) {
                        continue;
                    }
                    try {
                        $stored = $this->media->store($row['url'], (int)$this->site->id, $name.' cover');
                    } catch (MediaMissingException $e) {
                        continue;
                    }
                    $uploaded[] = (int)$stored['file']->id;
                    $prepared[] = ['kind' => Ceramic3dProjectMedia::KIND_COVER, 'url' => $row['url'], 'priority' => 0, 'pitch' => null, 'yaw' => null,
                        'source_hash' => $row['source_hash'], 'source_etag' => $stored['etag'], 'storage_file_id' => (int)$stored['file']->id];
                    break;
                }
            }
        } catch (\Throwable $e) {
            foreach ($uploaded as $fileId) {
                $this->deleteStorageFile($fileId);
            }
            throw $e;
        }

        return [$prepared, $uploaded];
    }

    /**
     * Записать строки медиа; вернуть файлы панорам, которые больше не нужны.
     */
    protected function writeMedia(Ceramic3dProject $model, array $prepared, array $existing): array
    {
        $keep = [];
        $orphans = [];
        foreach ($prepared as $row) {
            $key = $row['kind'].':'.$row['source_hash'];
            /** @var Ceramic3dProjectMedia $media */
            $media = $existing[$key] ?? new Ceramic3dProjectMedia(['ceramic3d_project_id' => (int)$model->id, 'kind' => $row['kind'], 'source_hash' => $row['source_hash']]);
            if ($row['kind'] === Ceramic3dProjectMedia::KIND_PANO && $media->storage_file_id && (int)$media->storage_file_id !== (int)$row['storage_file_id']) {
                $orphans[] = (int)$media->storage_file_id;
            }
            $media->source_url = $row['url'];
            $media->priority = (int)$row['priority'];
            $media->source_etag = $row['source_etag'];
            $media->storage_file_id = (int)$row['storage_file_id'];
            $media->pitch = $row['pitch'];
            $media->yaw = $row['yaw'];
            $media->save(false);
            $keep[$key] = true;
        }
        foreach ($existing as $key => $media) {
            if (isset($keep[$key])) {
                continue;
            }
            if ($media->kind === Ceramic3dProjectMedia::KIND_PANO && $media->storage_file_id) {
                $orphans[] = (int)$media->storage_file_id;
            }
            $media->delete();
        }

        return $orphans;
    }

    /** Состав проекта: ручные привязки сохраняются. */
    protected function writeItems(Ceramic3dProject $model, array $items): void
    {
        $existing = Ceramic3dProjectItem::find()->andWhere(['ceramic3d_project_id' => (int)$model->id])->indexBy('source_item_id')->all();
        $rows = [];
        foreach ($items as $item) {
            if (!isset($item['id']) || !is_string($item['id']) || !preg_match('/^[0-9a-f-]{36}$/', $item['id'])) {
                continue;
            }
            $id = $item['id'];
            if (isset($rows[$id])) {
                $rows[$id]['count'] += (int)($item['count'] ?? 0);
                continue;
            }
            $rows[$id] = $item + ['count' => 0];
            $rows[$id]['count'] = (int)($item['count'] ?? 0);
        }
        $priority = 0;
        foreach ($rows as $id => $item) {
            /** @var Ceramic3dProjectItem $row */
            $row = $existing[$id] ?? new Ceramic3dProjectItem(['ceramic3d_project_id' => (int)$model->id, 'source_item_id' => $id]);
            $vendorCode = mb_substr(trim((string)($item['vendor_code'] ?? '')), 0, 255);
            if (!$row->isNewRecord && $row->vendor_code !== $vendorCode && $row->match_method !== Ceramic3dProjectItem::MATCH_MANUAL) {
                $row->shop_product_id = null;
                $row->match_method = null;
                $row->match_count = 0;
            }
            $row->priority = $priority++;
            $row->name = mb_substr((string)($item['name'] ?? ''), 0, 255);
            $row->vendor_code = $vendorCode;
            $row->manufacturer_name = isset($item['manufacturer_name']) ? mb_substr((string)$item['manufacturer_name'], 0, 255) : null;
            $row->collection_name = isset($item['collection_name']) ? mb_substr((string)$item['collection_name'], 0, 255) : null;
            $row->quantity = max(0, (int)$item['count']);
            $row->area = isset($item['area']) && is_numeric($item['area']) ? (float)$item['area'] : null;
            $row->preview_url = isset($item['preview_url']) && is_string($item['preview_url']) ? mb_substr($item['preview_url'], 0, 1024) : null;
            $row->save(false);
        }
        foreach ($existing as $id => $row) {
            if (!isset($rows[$id])) {
                $row->delete();
            }
        }
    }

    protected function lockProject(int $id): ?Ceramic3dProject
    {
        return Ceramic3dProject::findBySql('SELECT * FROM '.Ceramic3dProject::tableName().' WHERE id = :id FOR UPDATE', [':id' => $id])->one();
    }

    protected function projectName(array $project, array $g): string
    {
        $name = trim((string)($project['name'] ?? ''));
        if ($name === '') {
            $name = 'Проект'.(!empty($g['number']) ? ' № '.$g['number'] : '');
        }

        return mb_substr($name, 0, 255);
    }

    protected function roomTypeName(string $value): string
    {
        if ($this->roomTypes === null) {
            try {
                $this->roomTypes = $this->client->roomTypes();
            } catch (GalleryApiException $e) {
                $this->roomTypes = [];
            }
        }

        return $this->roomTypes[$value] ?? $value;
    }

    protected function deleteStorageFile(int $fileId): void
    {
        try {
            $file = CmsStorageFile::findOne($fileId);
            if ($file) {
                $file->delete();
            }
        } catch (\Throwable $e) {
            \Yii::warning('Ceramic3D: не удалён файл хранилища '.$fileId.': '.$e->getMessage(), self::class);
        }
    }

    protected function label(array $g): string
    {
        return !empty($g['number']) ? '№ '.$g['number'] : (string)($g['id'] ?? '');
    }

    protected function stage(string $stage, string $message): void
    {
        if ($this->reporter) {
            $this->reporter->setStage($stage, $message);
        }
    }

    protected function info(string $message): void
    {
        if ($this->reporter) {
            $this->reporter->info($message);
        }
    }

    protected function warning(string $message): void
    {
        if ($this->reporter) {
            $this->reporter->warning($message);
            $this->reporter->countWarning();
        }
    }

    protected function count(string $kind): void
    {
        if (!$this->reporter) {
            return;
        }
        if ($kind === 'success') {
            $this->reporter->countSuccess();
        } elseif ($kind === 'skipped') {
            $this->reporter->countSkipped();
        }
    }

    protected function itemError($galleryItem, string $message): void
    {
        $this->stats['errors']++;
        if ($this->reporter) {
            $id = is_array($galleryItem) ? (string)($galleryItem['id'] ?? '') : '';
            $this->reporter->itemError('gallery_project', $id, $message);
        }
    }
}
