<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d;

use skeeks\cms\ceramic3d\models\Ceramic3dExcluded;
use skeeks\cms\ceramic3d\models\Ceramic3dProject;
use skeeks\cms\ceramic3d\models\Ceramic3dProjectMedia;
use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsStorageFile;
use yii\base\BootstrapInterface;
use yii\base\Event;
use yii\db\ActiveRecord;

/**
 * Подключение решения без правки других пакетов.
 *
 * - Удалённый на сайте проект запоминается в ceramic3d_excluded, и синхронизация
 *   его не возвращает; файлы его панорам удаляются вместе с ним.
 * - Шаблоны пакета (страница проекта, список) добавляются в конец путей темы
 *   `@app/views`: тема сайта перекрывает их своими файлами с тем же именем.
 */
class Bootstrap implements BootstrapInterface
{
    const VIEWS = '@skeeks/cms/ceramic3d/views/front';

    /** @var array element id => ids of pano files */
    private static $pendingPanoFiles = [];

    public function bootstrap($app)
    {
        Event::on(CmsContentElement::class, ActiveRecord::EVENT_BEFORE_DELETE, [self::class, 'beforeElementDelete']);
        Event::on(CmsContentElement::class, ActiveRecord::EVENT_AFTER_DELETE, [self::class, 'afterElementDelete']);

        if ($app instanceof \yii\web\Application) {
            $app->on(\yii\web\Application::EVENT_BEFORE_ACTION, [self::class, 'addThemeViews']);
        }
    }

    public static function beforeElementDelete(Event $event)
    {
        /** @var CmsContentElement $element */
        $element = $event->sender;
        try {
            $project = Ceramic3dProject::findOne((int)$element->id);
        } catch (\yii\db\Exception $e) {
            return; // таблиц ещё нет (миграции не применены)
        }
        if (!$project) {
            return;
        }
        Ceramic3dExcluded::remember($project, (string)$element->name);
        self::$pendingPanoFiles[(int)$element->id] = Ceramic3dProjectMedia::find()
            ->select('storage_file_id')
            ->andWhere(['ceramic3d_project_id' => (int)$project->id, 'kind' => Ceramic3dProjectMedia::KIND_PANO])
            ->andWhere(['not', ['storage_file_id' => null]])
            ->column();
    }

    public static function afterElementDelete(Event $event)
    {
        $id = (int)$event->sender->id;
        $fileIds = self::$pendingPanoFiles[$id] ?? [];
        unset(self::$pendingPanoFiles[$id]);
        foreach ($fileIds as $fileId) {
            $file = CmsStorageFile::findOne((int)$fileId);
            if ($file) {
                $file->delete();
            }
        }
    }

    public static function addThemeViews($event)
    {
        $view = \Yii::$app->view;
        if (!$view->theme || !isset($view->theme->pathMap['@app/views'])) {
            return;
        }
        $paths = (array)$view->theme->pathMap['@app/views'];
        if (!in_array(self::VIEWS, $paths, true)) {
            $paths[] = self::VIEWS;
            $view->theme->pathMap['@app/views'] = $paths;
        }
    }
}
