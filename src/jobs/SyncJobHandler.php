<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\jobs;

use skeeks\cms\ceramic3d\sync\GallerySync;
use skeeks\cms\job\contracts\JobReporterInterface;
use skeeks\cms\job\handlers\AbstractJobHandler;
use skeeks\cms\job\models\CmsJobRun;
use skeeks\cms\job\runtime\JobContext;

/**
 * Загрузка проектов галереи Ceramic3D на сайт запуска.
 *
 * Расписание (cms-agent) и кнопка в админке только ставят это задание;
 * ключ API в payload, курсор и тексты ошибок не попадает.
 */
class SyncJobHandler extends AbstractJobHandler
{
    const TYPE = 'ceramic3d.sync';

    /** Страниц ленты (по 100 проектов) за один процесс; остальное — продолжение. */
    public $pagesPerRun = 10;

    public static function key(array $payload, $run): string
    {
        return self::TYPE.':'.(int)$run->cms_site_id;
    }

    public static function resource(array $payload, $run): string
    {
        return 'ceramic3d:site:'.(int)$run->cms_site_id;
    }

    public function run(JobContext $context, JobReporterInterface $reporter): void
    {
        $site = $context->getSite();
        if (!$site) {
            throw new \RuntimeException('Сайт запуска не найден.');
        }
        $settings = \Yii::$app->ceramic3d->forSite($site);
        $run = $context->getRun();

        if ($run->trigger_type === CmsJobRun::TRIGGER_SCHEDULE && (!$settings->is_sync_enabled || !$settings->isConfigured)) {
            $reporter->setStage('skipped', 'Загрузка по расписанию выключена или решение не настроено');
            $reporter->setResult(['skipped' => true]);
            return;
        }

        $sync = new GallerySync($settings, $site, $settings->createClient(), $reporter);
        $complete = $sync->run($this->pagesPerRun);
        if ($reporter->isCancelled()) {
            return;
        }
        if (!$complete) {
            $reporter->setStage('continue', 'Галерея большая: загрузка продолжится в новом процессе');
            $context->requestRequeue(5);
        }

        $s = $sync->stats;
        $message = 'Готово: новых проектов '.$s['created'].', обновлено '.$s['updated'].', скрыто '.$s['hidden'].', без изменений '.$s['skipped'].'.';
        $reporter->setStage('complete', $message);
        $reporter->setResult($s);
    }
}
