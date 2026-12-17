<?php
/**
 * @var $this \yii\web\View
 * @var $settings \skeeks\cms\ceramic3d\Ceramic3dComponent
 * @var $state \skeeks\cms\ceramic3d\models\Ceramic3dSyncState|null
 */
use skeeks\cms\backend\widgets\BackendSurfaceWidget;
use skeeks\cms\ceramic3d\Ceramic3dComponent;
use skeeks\cms\ceramic3d\controllers\AdminProjectController;
use yii\helpers\Html;

$keyState = $settings->getKeyState();
$lines = [];
if ($keyState === Ceramic3dComponent::KEY_STATE_NONE) {
    $lines[] = 'Ключ API Ceramic3D не задан — укажите его в настройках.';
} elseif ($keyState === Ceramic3dComponent::KEY_STATE_REENTER) {
    $lines[] = 'Ключ API нужно ввести заново: на сайте сменился ключ шифрования.';
} elseif ($keyState === Ceramic3dComponent::KEY_STATE_NO_CIPHER) {
    $lines[] = 'На сайте не задан ключ шифрования: ключ API негде надёжно сохранить.';
}
if (!$settings->cms_content_id || !$settings->cms_tree_id) {
    $lines[] = 'Не выбраны вид контента и раздел для проектов — нажмите «Подготовить сайт».';
}
$tree = $settings->getCmsTree();

$content = Html::tag('p', 'Проекты загружаются из галереи Ceramic3D: на сайт попадают опубликованные проекты с панорамами 360°, рендерами и плиткой. Плитка проекта сопоставляется с товарами сайта по артикулу; ошибочную привязку можно поправить в составе проекта.');
foreach ($lines as $line) {
    $content .= Html::tag('p', Html::encode($line), ['class' => 'text-danger', 'role' => 'status']);
}
$facts = [];
if ($tree) {
    $facts[] = 'Раздел на сайте: '.Html::a(Html::encode($tree->name), $tree->absoluteUrl, ['target' => '_blank', 'rel' => 'noopener', 'data-pjax' => 0]);
}
$facts[] = 'Загрузка по расписанию: '.($settings->is_sync_enabled ? 'раз в час' : 'выключена');
if ($state && $state->last_success_at) {
    $facts[] = 'Последняя полная загрузка: '.\Yii::$app->formatter->asDatetime($state->last_success_at);
}
$content .= Html::tag('p', implode(' · ', $facts), ['class' => 'sx-collection-cell__secondary']);

$actions = [];
if ($settings->isConfigured) {
    $actions[] = \skeeks\cms\job\widgets\JobButton::widget([
        'startUrl' => ['start-job'],
        'statusUrl' => ['job-status'],
        'label' => 'Загрузить сейчас',
        'primary' => true,
    ]);
}
if (!$settings->cms_content_id || !$settings->cms_tree_id) {
    $actions[] = Html::beginForm(['install'], 'post', ['data-pjax' => 0])
        .Html::submitButton('Подготовить сайт', ['class' => 'sx-button sx-button--primary'])
        .Html::endForm();
}
$actions[] = Html::a('Настройки', AdminProjectController::settingsUrl(), ['class' => 'sx-button sx-button--secondary', 'data-pjax' => 0]);

echo BackendSurfaceWidget::widget([
    'title' => 'Галерея Ceramic3D',
    'content' => $content,
    'actions' => $actions,
    'options' => ['class' => 'sx-ceramic3d-head', 'style' => 'margin-bottom: 1rem;'],
]);
