<?php
/**
 * Раздел «Готовые проекты»: проекты раздела карточками, фильтр по помещению.
 * Тема сайта перекрывает шаблон файлом modules/cms/tree/ceramic3d-projects.php.
 *
 * Список выводится через ListView: так страницы подгружаются кнопкой «Показать ещё»
 * (общий пейджер, как у товаров), а SEO-компонент сам объявляет параметр страницы
 * в каноническом адресе. Параметр фильтра room объявляется здесь же — иначе
 * канонический адрес сайта перенаправляет ?room= на раздел без фильтра.
 *
 * @var $this \yii\web\View
 * @var $model \skeeks\cms\models\CmsTree
 */
use skeeks\cms\ceramic3d\assets\ProjectAsset;
use skeeks\cms\backend\widgets\BackendScrollAndSpPager;
use skeeks\cms\ceramic3d\models\Ceramic3dProject;
use yii\data\ActiveDataProvider;
use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\ListView;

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
if (isset(\Yii::$app->seo) && \Yii::$app->seo->canUrl) {
    \Yii::$app->seo->canUrl->ADDimportant_pname('room');
}
$dataProvider = new ActiveDataProvider(['query' => $query, 'pagination' => ['defaultPageSize' => 24], 'sort' => false]);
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
        <?= ListView::widget([
            'dataProvider' => $dataProvider,
            'itemView'     => '@skeeks/cms/ceramic3d/views/widgets/_list-item',
            'itemOptions'  => ['tag' => false],
            'options'      => ['tag' => 'div', 'class' => 'c3d-list'],
            'summary'      => false,
            'emptyText'    => false,
            'layout'       => '<div class="c3d-grid">{items}</div><div class="c3d-pager">{pager}</div>',
            'pager'        => [
                'class'     => BackendScrollAndSpPager::class,
                'container' => '.c3d-grid',
                'item'      => '.c3d-card',
                //По умолчанию пейджер ищет '.list-view .pagination' — у списка решения свой класс
                'paginationSelector' => '.c3d-list .pagination',
            ],
        ]) ?>
    <?php else : ?>
        <p class="c3d__muted">Проекты скоро появятся.</p>
    <?php endif; ?>

    <?php if ($model->description_full) : ?>
        <div class="c3d-projects__text"><?= $model->description_full ?></div>
    <?php endif; ?>
</section>
