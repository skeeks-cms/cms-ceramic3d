<?php
/**
 * @var $this \yii\web\View
 * @var $project \skeeks\cms\ceramic3d\models\Ceramic3dProject
 * @var $products array[] item, element, shopProduct, money, measure, need (TileQuantity::calc), cartQuantity
 * @var $others \skeeks\cms\ceramic3d\models\Ceramic3dProjectItem[]
 * @var $total \skeeks\cms\money\Money|null
 */
use yii\helpers\Html;

if (!$products && !$others) {
    return;
}
?>
<section class="c3d-project-tiles">
    <h2>Плитка в проекте</h2>
    <?php if ($products) : ?>
        <div class="c3d-tiles">
            <?php foreach ($products as $row) :
                /** @var \skeeks\cms\shop\models\ShopCmsContentElement $element */
                $element = $row['element'];
                $item = $row['item'];
                $image = $element->image;
                $src = $image ? \Yii::$app->imaging->getPreview($image, new \skeeks\cms\components\imaging\filters\Thumbnail(['w' => 192, 'h' => 192]))->src : null;
                ?>
                <div class="c3d-tile">
                    <a class="c3d-tile__photo" href="<?= Html::encode($element->url) ?>" data-pjax="0">
                        <?php if ($src) : ?>
                            <img src="<?= Html::encode($src) ?>" alt="<?= Html::encode($element->name) ?>" loading="lazy" width="96" height="96">
                        <?php endif; ?>
                    </a>
                    <div>
                        <a class="c3d-tile__name" href="<?= Html::encode($element->url) ?>" data-pjax="0"><?= Html::encode($element->name) ?></a>
                        <div class="c3d-tile__meta">
                            <?= Html::encode(trim(implode(' · ', array_filter([$item->manufacturer_name, $item->collection_name, 'арт. '.$item->vendor_code])))) ?>
                        </div>
                        <div class="c3d-tile__meta">В проекте: <?= (int)$item->quantity ?> шт.<?php
                            $need = $row['need'];
                            if ($need && $row['measure'] && $row['measure'] !== 'шт' && $row['measure'] !== 'шт.') {
                                echo ' ≈ '.Html::encode(\Yii::$app->formatter->asDecimal($need['need'], 1).' '.$row['measure']);
                            }
                            if ($need && $need['packs']) {
                                echo ' ('.(int)$need['packs'].' уп.)';
                            }
                        ?></div>
                    </div>
                    <div class="c3d-tile__buy">
                        <?php if ($row['money']) : ?>
                            <span class="c3d-tile__price"><?= Html::encode((string)$row['money']) ?><?= $row['measure'] ? Html::encode(' / '.$row['measure']) : '' ?></span>
                            <a href="<?= Html::encode($element->url) ?>" class="btn btn-primary btn-sm" data-pjax="0"
                               onclick="if (window.sx && sx.Shop && sx.Shop.addProduct) { sx.Shop.addProduct(<?= (int)$row['shopProduct']->id ?>, <?= (float)$row['cartQuantity'] ?>); return false; }">В корзину</a>
                        <?php else : ?>
                            <a href="<?= Html::encode($element->url) ?>" class="btn btn-outline-secondary btn-sm" data-pjax="0">Подробнее</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($total) : ?>
            <p class="c3d-total">Плитка для проекта — от <strong><?= Html::encode((string)$total) ?></strong> <span class="c3d__muted">без запаса на подрезку</span></p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($others) : ?>
        <p class="c3d__muted"><?= $products ? 'Ещё в проекте:' : 'Материалы проекта:' ?></p>
        <ul class="c3d-other">
            <?php foreach ($others as $item) : ?>
                <li><?= Html::encode(trim(implode(' · ', array_filter([$item->manufacturer_name, $item->collection_name, $item->vendor_code])))) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
