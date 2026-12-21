<?php
/**
 * Карточка проекта в списке и в блоке «Эта плитка в проектах».
 *
 * @var $this \yii\web\View
 * @var $project \skeeks\cms\ceramic3d\models\Ceramic3dProject
 */
use yii\helpers\Html;

$element = $project->element;
if (!$element) {
    return;
}
$image = $element->image;
$src = $image ? \Yii::$app->imaging->getPreview($image, new \skeeks\cms\components\imaging\filters\Thumbnail(['w' => 640, 'h' => 480, 'm' => \Imagine\Image\ManipulatorInterface::THUMBNAIL_OUTBOUND]))->src : null;
$meta = array_filter([
    $project->room_type_name,
    $project->items_total ? 'материалов: '.(int)$project->items_total : null,
]);
?>
<a class="c3d-card" href="<?= Html::encode($element->url) ?>" data-pjax="0">
    <span class="c3d-card__photo">
        <?php if ($src) : ?>
            <img src="<?= Html::encode($src) ?>" alt="<?= Html::encode($element->name) ?>" loading="lazy" width="640" height="480">
        <?php endif; ?>
        <?php if ($project->getPanos()->exists()) : ?>
            <span class="c3d-card__badge">360°</span>
        <?php endif; ?>
    </span>
    <span class="c3d-card__body">
        <span class="c3d-card__title"><?= Html::encode($element->name) ?></span>
        <span class="c3d-card__meta"><?= Html::encode(trim(($project->number ? '№ '.$project->number : '').($meta ? ' · '.implode(' · ', $meta) : ''), ' ·')) ?></span>
    </span>
</a>
