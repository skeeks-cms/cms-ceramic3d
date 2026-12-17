<?php
/**
 * @var $this \yii\web\View
 * @var $projects \skeeks\cms\ceramic3d\models\Ceramic3dProject[]
 * @var $title string
 */
use yii\helpers\Html;
?>
<section class="c3d c3d-product-projects">
    <?php if ($title) : ?>
        <h2><?= Html::encode($title) ?></h2>
    <?php endif; ?>
    <div class="c3d-grid">
        <?php foreach ($projects as $project) : ?>
            <?= $this->render('@skeeks/cms/ceramic3d/views/widgets/_card', ['project' => $project]) ?>
        <?php endforeach; ?>
    </div>
</section>
