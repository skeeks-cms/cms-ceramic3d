<?php
/**
 * Stand only: test products of the site with SKUs from the pilot gallery, so that
 * matching and the project page can be checked on a site without that catalog.
 *   CERAMIC3D_STAND=local TEST_SITE_ID=6 TEST_CONTENT_ID=7 php tests/stand-products.php
 * Products are found again by external_id "ceramic3d-test-N" (a repeat changes nothing).
 */
if (getenv('CERAMIC3D_STAND') !== 'local') {
    throw new RuntimeException('Set CERAMIC3D_STAND=local.');
}
require __DIR__.'/support/app.php';

use skeeks\cms\models\CmsContent;
use skeeks\cms\shop\models\ShopCmsContentElement;
use skeeks\cms\shop\models\ShopProduct;

$content = CmsContent::findOne((int)getenv('TEST_CONTENT_ID'));
if (!$content) {
    throw new RuntimeException('Set TEST_CONTENT_ID of a product content.');
}
$fixtures = [
    1 => ['GFU04URB70R', 'Тест Ceramic3D: керамогранит Alma Ceramica Urban 60×60', 1890, '055'],
    2 => ['GFU04URB70R', 'Тест Ceramic3D: керамогранит Alma Ceramica Urban (дубль)', 2100, '055'],
    3 => ['NR130', 'Тест Ceramic3D: керамогранит Primavera Lamia White Matt', 1450, '055'],
    4 => ['GFU6060BTP00R', 'Тест Ceramic3D: керамогранит Alma Ceramica Beton PRO', 1290, '796'],
];
foreach ($fixtures as $n => [$sku, $name, $price, $measure]) {
    $element = ShopCmsContentElement::find()->andWhere(['cms_site_id' => $site->id, 'external_id' => 'ceramic3d-test-'.$n])->one();
    $tx = Yii::$app->db->beginTransaction();
    if (!$element) {
        $treeId = ShopCmsContentElement::find()->select('tree_id')->andWhere(['content_id' => $content->id, 'cms_site_id' => $site->id])->andWhere(['not', ['tree_id' => null]])->scalar();
        $element = new ShopCmsContentElement(['content_id' => $content->id, 'cms_site_id' => $site->id, 'tree_id' => $treeId ?: null, 'external_id' => 'ceramic3d-test-'.$n]);
    }
    $element->name = $name;
    $element->active = 'Y';
    if (!$element->save()) {
        throw new RuntimeException('Element: '.json_encode($element->errors, JSON_UNESCAPED_UNICODE));
    }
    $product = ShopProduct::findOne($element->id) ?: new ShopProduct(['id' => $element->id]);
    $product->brand_sku = $sku;
    $product->measure_code = $measure;
    $product->baseProductPriceValue = $price;
    $product->baseProductPriceCurrency = 'RUB';
    if (!$product->save()) {
        throw new RuntimeException('Product: '.json_encode($product->errors, JSON_UNESCAPED_UNICODE));
    }
    $tx->commit();
    echo $n.': #'.$element->id.' '.$sku.' '.$price."\n";
}
