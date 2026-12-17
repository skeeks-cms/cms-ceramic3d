<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\console\controllers;

use skeeks\cms\ceramic3d\jobs\SyncJobHandler;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Готовые проекты Ceramic3D из консоли.
 *
 * `CMS_SITE=<id> php yii ceramic3d/sync/push` — поставить загрузку в очередь
 * (выполнит обработчик канала ceramic3d).
 */
class SyncController extends Controller
{
    public function actionPush()
    {
        $site = \Yii::$app->skeeks->site;
        $run = \Yii::$app->jobs->push(SyncJobHandler::TYPE, [], [
            'siteId' => $site->id,
            'title' => 'Готовые проекты Ceramic3D: загрузка',
            'triggerType' => 'manual',
            'triggerRef' => 'ceramic3d:console',
        ]);
        $this->stdout($run ? 'Поставлено задание #'.$run->id.PHP_EOL : 'Загрузка уже стоит в очереди или выполняется.'.PHP_EOL);

        return ExitCode::OK;
    }
}
