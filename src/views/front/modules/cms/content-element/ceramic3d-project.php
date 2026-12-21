<?php
/**
 * Страница готового проекта Ceramic3D: панорама 360°, рендеры, плитка с ценами.
 * Тема сайта перекрывает шаблон файлом modules/cms/content-element/ceramic3d-project.php.
 *
 * @var $this \yii\web\View
 * @var $model \skeeks\cms\models\CmsContentElement
 */
use skeeks\cms\ceramic3d\assets\PanoAsset;
use skeeks\cms\ceramic3d\assets\ProjectAsset;
use skeeks\cms\ceramic3d\models\Ceramic3dProject;
use skeeks\cms\ceramic3d\widgets\ProjectTilesWidget;
use Imagine\Image\ManipulatorInterface;
use skeeks\cms\assets\FancyboxAssets;
use skeeks\cms\components\imaging\filters\Thumbnail;
use yii\helpers\Html;
use yii\helpers\Json;

$project = Ceramic3dProject::findOne((int)$model->id);
ProjectAsset::register($this);

$cover = $model->image;
$coverSrc = $cover ? \Yii::$app->imaging->getPreview($cover, new Thumbnail(['w' => 1280, 'h' => 720]))->src : null;
$panos = [];
if ($project) {
    foreach ($project->panos as $i => $pano) {
        if (!$pano->storageFile) {
            continue;
        }
        $panos[] = [
            'src' => $pano->storageFile->src,
            'yaw' => $pano->yaw !== null ? (float)$pano->yaw : 0,
            'pitch' => $pano->pitch !== null ? (float)$pano->pitch : 0,
            'preview' => $i === 0 ? $coverSrc : null,
        ];
    }
}
if ($panos) {
    PanoAsset::register($this);
}
?>
<section class="c3d c3d-project container">
    <?= $this->render('@skeeks/cms/ceramic3d/views/front/_breadcrumbs') ?>
    <h1><?= Html::encode($model->seoName ?? $model->name) ?></h1>
    <?php if ($project) : ?>
        <div class="c3d-project__meta">
            <?php if ($project->number) : ?><span>Проект № <?= Html::encode($project->number) ?></span><?php endif; ?>
            <?php if ($project->room_type_name) : ?><span><?= Html::encode($project->room_type_name) ?></span><?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($panos) : ?>
        <div class="c3d-pano" data-c3d-pano data-panos="<?= Html::encode(Json::encode($panos)) ?>">
            <div class="c3d-pano__stage" data-c3d-pano-stage role="img" aria-label="Панорама 360° проекта <?= Html::encode($model->name) ?>"></div>
            <?php if (count($panos) > 1) : ?>
                <div class="c3d-pano__switch">
                    <?php foreach ($panos as $i => $pano) : ?>
                        <button type="button" data-c3d-pano-switch="<?= $i ?>" aria-pressed="<?= $i ? 'false' : 'true' ?>" class="<?= $i ? '' : 'is-active' ?>">Ракурс <?= $i + 1 ?></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php elseif ($coverSrc) : ?>
        <p><img src="<?= Html::encode($coverSrc) ?>" alt="<?= Html::encode($model->name) ?>" style="width:100%; height:auto; border-radius: var(--c3d-radius);"></p>
    <?php endif; ?>

    <?php if ($model->description_short) : ?>
        <div class="c3d-project__text"><?= $model->description_short ?></div>
    <?php endif; ?>

    <?php $images = $model->images; ?>
    <?php if ($images) : ?>
        <?php FancyboxAssets::register($this); ?>
        <h2>Визуализация</h2>
        <div class="c3d-photos">
            <?php foreach ($images as $image) : ?>
                <a href="<?= Html::encode($image->src) ?>" data-fancybox="c3d-renders" data-caption="<?= Html::encode($model->name) ?>" data-pjax="0">
                    <img src="<?= Html::encode(\Yii::$app->imaging->getPreview($image, new Thumbnail(['w' => 480, 'h' => 640, 'm' => ManipulatorInterface::THUMBNAIL_OUTBOUND]))->src) ?>" alt="<?= Html::encode($model->name) ?>" loading="lazy" width="480" height="640">
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($project) : ?>
        <?= ProjectTilesWidget::widget(['project' => $project]) ?>
    <?php endif; ?>

    <?php if ($model->description_full) : ?>
        <div class="c3d-project__text"><?= $model->description_full ?></div>
    <?php endif; ?>
</section>
