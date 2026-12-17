<?php
/**
 * Раздел «Готовые проекты»: проекты раздела карточками, фильтр по помещению.
 * Тема сайта перекрывает шаблон файлом modules/cms/tree/ceramic3d-projects.php.
 *
 * @var $this \yii\web\View
 * @var $model \skeeks\cms\models\CmsTree
 */
use skeeks\cms\ceramic3d\assets\ProjectAsset;
use skeeks\cms\ceramic3d\models\Ceramic3dProject;
use yii\data\ActiveDataProvider;
use yii\helpers\Html;
use yii\helpers\Url;

ProjectAsset::register($this);
$siteId = (int)\Yii::$app->skeeks->site->id;
$base = Ceramic3dProject::find()->alias('p')
    ->innerJoin(['e' => '{{%cms_content_element}}'], 'e.id = p.id')
    ->andWhere(['p.cms_site_id' => $siteId, 'e.active' => 'Y', 'e.tree_id' => (int)$model->id]);

$rooms = (clone $base)->select(['p.room_type', 'p.room_type_name', 'cnt' => 'COUNT(*)'])
    ->andWhere(['not', ['p.room_type' => null]])
    ->groupBy(['p.room_type', 'p.room_type_name'])->orderBy(['cnt' => SORT_DESC])->asArray()->all();
$room = (string)\Yii::$app->request->get('room', '');
$query = (clone $base)->with('element')->orderBy(['p.number' => SORT_DESC, 'p.id' => SORT_DESC]);
$roomCodes = array_column($rooms, 'room_type');
if ($room !== '' && in_array($room, $roomCodes, true)) {
    $query->andWhere(['p.room_type' => $room]);
} else {
    $room = '';
}
$dataProvider = new ActiveDataProvider(['query' => $query, 'pagination' => ['pageSize' => 24, 'pageSizeParam' => false], 'sort' => false]);
?>
<section class="c3d c3d-projects container">
    <?= $this->render('@skeeks/cms/ceramic3d/views/front/_breadcrumbs') ?>
    <h1><?= Html::encode($model->seoName ?? $model->name) ?></h1>
    <?php if ($model->description_short) : ?>
        <div class="c3d-projects__text"><?= $model->description_short ?></div>
    <?php endif; ?>

    <?php if (count($rooms) > 1) : ?>
        <ul class="c3d-filter" aria-label="Помещение">
            <li><a href="<?= Html::encode(Url::current(['room' => null, 'page' => null])) ?>" class="<?= $room === '' ? 'is-active' : '' ?>" data-pjax="0">Все</a></li>
            <?php foreach ($rooms as $row) : ?>
                <li><a href="<?= Html::encode(Url::current(['room' => $row['room_type'], 'page' => null])) ?>" class="<?= $room === $row['room_type'] ? 'is-active' : '' ?>" data-pjax="0" rel="nofollow"><?= Html::encode($row['room_type_name'] ?: $row['room_type']) ?> (<?= (int)$row['cnt'] ?>)</a></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($dataProvider->getTotalCount()) : ?>
        <div class="c3d-grid">
            <?php foreach ($dataProvider->getModels() as $project) : ?>
                <?= $this->render('@skeeks/cms/ceramic3d/views/widgets/_card', ['project' => $project]) ?>
            <?php endforeach; ?>
        </div>
        <?= \yii\widgets\LinkPager::widget(['pagination' => $dataProvider->getPagination(), 'options' => ['class' => 'pagination c3d-pager']]) ?>
    <?php else : ?>
        <p class="c3d__muted">Проекты скоро появятся.</p>
    <?php endif; ?>

    <?php if ($model->description_full) : ?>
        <div class="c3d-projects__text"><?= $model->description_full ?></div>
    <?php endif; ?>
</section>
