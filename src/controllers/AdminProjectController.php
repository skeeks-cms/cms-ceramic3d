<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\controllers;

use skeeks\cms\backend\actions\BackendModelAction;
use skeeks\cms\backend\controllers\BackendModelStandartController;
use skeeks\cms\ceramic3d\Ceramic3dComponent;
use skeeks\cms\ceramic3d\Installer;
use skeeks\cms\ceramic3d\jobs\SyncJobHandler;
use skeeks\cms\ceramic3d\models\Ceramic3dProject;
use skeeks\cms\ceramic3d\models\Ceramic3dProjectItem;
use skeeks\cms\ceramic3d\models\Ceramic3dSyncState;
use skeeks\cms\ceramic3d\sync\ProductMatcher;
use skeeks\cms\job\models\CmsJobRun;
use skeeks\cms\rbac\CmsManager;
use skeeks\yii2\form\fields\BoolField;
use yii\base\Event;
use yii\helpers\ArrayHelper;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\web\Response;

/**
 * «Готовые проекты (Ceramic3D)» в админке: список проектов сайта, загрузка из
 * галереи, состав проекта и ручная привязка позиций к товарам.
 *
 * Редактирование текста, SEO и картинок проекта — штатная форма элемента
 * контента. Удаление проекта удаляет элемент; синхронизация его больше не
 * возвращает.
 */
class AdminProjectController extends BackendModelStandartController
{
    public function init()
    {
        $this->name = 'Готовые проекты (Ceramic3D)';
        $this->modelShowAttribute = 'title';
        $this->modelClassName = Ceramic3dProject::class;
        $this->generateAccessActions = false;
        $this->permissionName = CmsManager::PERMISSION_ROLE_ADMIN_ACCESS;

        parent::init();
    }

    public function actions()
    {
        $actions = ArrayHelper::merge(parent::actions(), [
            'index' => [
                'filters' => false,
                'backendShowings' => false,
                'on beforeRender' => function (Event $e) {
                    $e->content = $this->renderPartial('_index-head', [
                        'settings' => \Yii::$app->ceramic3d,
                        'state' => Ceramic3dSyncState::findOne(['cms_site_id' => \Yii::$app->skeeks->site->id]),
                    ]);
                },
                'grid' => [
                    'on init' => function (Event $e) {
                        $query = $e->sender->dataProvider->query;
                        $query->andWhere([Ceramic3dProject::tableName().'.cms_site_id' => \Yii::$app->skeeks->site->id]);
                        $query->with('element');
                    },
                    'visibleColumns' => ['checkbox', 'actions', 'cover', 'title', 'room', 'state', 'items', 'synced_at'],
                    'columns' => [
                        'cover' => [
                            'label' => '',
                            'format' => 'raw',
                            'value' => function (Ceramic3dProject $project) {
                                $image = $project->element ? $project->element->image : null;
                                if (!$image) {
                                    return '';
                                }
                                $preview = \Yii::$app->imaging->getPreview($image, new \skeeks\cms\components\imaging\filters\Thumbnail(['w' => 192, 'h' => 144]));
                                return Html::img($preview->src, [
                                    'alt' => '', 'width' => 96, 'height' => 72, 'loading' => 'lazy', 'style' => 'object-fit: cover; border-radius: 4px;',
                                ]);
                            },
                        ],
                        'title' => [
                            'label' => 'Проект',
                            'format' => 'raw',
                            'value' => function (Ceramic3dProject $project) {
                                $title = Html::a(Html::encode($project->title), ['items', 'pk' => $project->id], ['class' => 'sx-collection-cell__primary', 'data-pjax' => 0]);
                                $links = [];
                                if ($project->element) {
                                    $links[] = Html::a('на сайте', $project->element->absoluteUrl, ['target' => '_blank', 'rel' => 'noopener', 'data-pjax' => 0]);
                                    $links[] = Html::a('текст и SEO', ['/cms/admin-cms-content-element/update', 'content_id' => $project->element->content_id, 'pk' => $project->id], ['data-pjax' => 0]);
                                }
                                return $title.Html::tag('span', implode(' · ', $links), ['class' => 'sx-collection-cell__secondary']);
                            },
                        ],
                        'room' => [
                            'label' => 'Помещение',
                            'value' => function (Ceramic3dProject $project) {
                                return (string)$project->room_type_name;
                            },
                        ],
                        'state' => [
                            'label' => 'На сайте',
                            'format' => 'raw',
                            'value' => function (Ceramic3dProject $project) {
                                $shown = $project->element && $project->element->active === 'Y';
                                $text = $shown ? 'Показан' : ($project->is_hidden ? 'Скрыт вручную' : 'Скрыт');
                                return Html::tag('span', Html::encode($text), ['class' => 'sx-collection-cell__primary'])
                                    .Html::tag('span', Html::encode('В Ceramic3D: '.mb_strtolower($project->statusText)), ['class' => 'sx-collection-cell__secondary']);
                            },
                        ],
                        'items' => [
                            'label' => 'Плитка найдена',
                            'format' => 'raw',
                            'value' => function (Ceramic3dProject $project) {
                                return Html::a((int)$project->items_matched.' из '.(int)$project->items_total, ['items', 'pk' => $project->id], ['data-pjax' => 0]);
                            },
                        ],
                        'synced_at' => [
                            'format' => 'datetime',
                        ],
                    ],
                ],
            ],

            'update' => [
                'name' => 'Показ на сайте',
                'fields' => [
                    'is_hidden' => [
                        'class' => BoolField::class,
                        'allowNull' => false,
                    ],
                ],
            ],

            'items' => [
                'class' => BackendModelAction::class,
                'name' => 'Состав и привязка',
                'icon' => 'fa fa-list',
                'priority' => 50,
                'callback' => [$this, 'items'],
            ],
        ]);
        unset($actions['create']);

        return $actions;
    }

    public function beforeAction($action)
    {
        // Чужой сайт: проект доступен только в админке своего сайта.
        if (in_array($action->id, ['update', 'items', 'delete'], true) && $this->model && (int)$this->model->cms_site_id !== (int)\Yii::$app->skeeks->site->id) {
            throw new \yii\web\NotFoundHttpException('Проект не найден.');
        }

        return parent::beforeAction($action);
    }

    /** Состав проекта и ручная привязка позиций. */
    public function items()
    {
        /** @var Ceramic3dProject $project */
        $project = $this->model;
        $matcher = new ProductMatcher();
        $request = \Yii::$app->request;
        $error = null;
        $notice = null;

        if ($request->isPost) {
            $item = Ceramic3dProjectItem::findOne(['id' => (int)$request->post('item_id'), 'ceramic3d_project_id' => (int)$project->id]);
            try {
                if (!$item) {
                    throw new \InvalidArgumentException('Позиция не найдена.');
                }
                if ($request->post('do') === 'auto') {
                    $matcher->resetToAuto($item);
                    $notice = 'Позиция «'.$item->vendor_code.'» снова сопоставляется по артикулу.';
                } else {
                    $matcher->bindManually($item, (string)$request->post('product'));
                    $notice = 'Привязка позиции «'.$item->vendor_code.'» сохранена.';
                }
            } catch (\InvalidArgumentException $e) {
                $error = $e->getMessage();
            }
            $project->refresh();
        }

        return $this->render('items', [
            'project' => $project,
            'items' => $project->getItems()->with(['productElement'])->all(),
            'error' => $error,
            'notice' => $notice,
        ]);
    }

    /** Подготовить сайт: вид контента и раздел. */
    public function actionInstall()
    {
        if (!\Yii::$app->request->isPost) {
            throw new \yii\web\MethodNotAllowedHttpException();
        }
        $site = \Yii::$app->skeeks->site;
        try {
            $result = (new Installer())->install($site, \Yii::$app->ceramic3d->forSite($site));
            \Yii::$app->session->setFlash('success', $result['created'] ? 'Создано: '.implode(', ', $result['created']).'.' : 'Вид контента и раздел уже были на месте.');
        } catch (\Throwable $e) {
            \Yii::$app->session->setFlash('error', 'Не удалось подготовить сайт: '.$e->getMessage());
        }

        return $this->redirect(['index']);
    }

    public function actionStartJob()
    {
        if (!\Yii::$app->request->isPost) {
            throw new \yii\web\MethodNotAllowedHttpException();
        }
        $site = \Yii::$app->skeeks->site;
        $settings = \Yii::$app->ceramic3d->forSite($site);
        if (!$settings->isConfigured) {
            \Yii::$app->response->format = Response::FORMAT_JSON;
            return ['success' => false, 'message' => 'Сначала задайте ключ API, вид контента и раздел в настройках решения.', 'run' => null];
        }
        $run = \Yii::$app->jobs->push(SyncJobHandler::TYPE, [], [
            'siteId' => $site->id,
            'title' => 'Готовые проекты Ceramic3D: загрузка',
            'triggerType' => CmsJobRun::TRIGGER_MANUAL,
            'triggerRef' => 'ceramic3d:admin',
        ]);

        return $this->jobResponse($run ?: $this->latestRun(true));
    }

    public function actionJobStatus()
    {
        return $this->jobResponse($this->latestRun(true) ?: $this->latestRun());
    }

    protected function latestRun(bool $activeOnly = false): ?CmsJobRun
    {
        $site = \Yii::$app->skeeks->site;
        $key = SyncJobHandler::TYPE.':'.(int)$site->id;

        return CmsJobRun::find()->andWhere([
            $activeOnly ? 'dedup_active' : 'dedup_key' => $key,
            'cms_site_id' => (int)$site->id,
            'job_type' => SyncJobHandler::TYPE,
        ])->orderBy(['id' => SORT_DESC])->one();
    }

    protected function jobResponse(?CmsJobRun $run)
    {
        \Yii::$app->response->format = Response::FORMAT_JSON;

        return ['success' => true, 'run' => $run ? [
            'id' => (int)$run->id,
            'status' => $run->status,
            'label' => $run->statusText,
            'finished' => $run->isFinished,
            'percent' => $run->progressPercent,
            'message' => $run->isFinished ? ($run->progress_message ?: $run->error_message) : $run->progress_message,
            'url' => Url::to(['/cmsJob/admin-cms-job-run/view', 'pk' => $run->id]),
            'windowUrl' => \skeeks\cms\backend\helpers\BackendUrlHelper::createByParams([
                '/cmsJob/admin-cms-job-run/view', 'pk' => $run->id,
            ])->enableEmptyLayout()->enableNoActions()->url,
        ] : null];
    }

    /** Ссылка на настройки решения. */
    public static function settingsUrl(): string
    {
        return Url::to(['/cms/admin-component-settings/index', 'componentClassName' => Ceramic3dComponent::class]);
    }
}
