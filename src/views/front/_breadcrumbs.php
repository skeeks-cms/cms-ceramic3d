<?php
/**
 * Хлебные крошки страниц решения (тема может перекрыть файл).
 *
 * @var $this \yii\web\View
 */
use yii\helpers\Html;

$parts = (array)\Yii::$app->breadcrumbs->parts;
if (count($parts) < 2) {
    return;
}
array_pop($parts);
?>
<nav class="c3d-breadcrumbs c3d__muted" aria-label="Навигация">
    <?php foreach ($parts as $i => $part) : ?>
        <?= $i ? ' / ' : '' ?><a href="<?= Html::encode($part['url']) ?>" data-pjax="0"><?= Html::encode($part['name']) ?></a>
    <?php endforeach; ?>
</nav>
