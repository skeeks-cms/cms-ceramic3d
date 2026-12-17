<?php
/**
 * @var $this \yii\web\View
 * @var $project \skeeks\cms\ceramic3d\models\Ceramic3dProject
 * @var $items \skeeks\cms\ceramic3d\models\Ceramic3dProjectItem[]
 * @var $error string|null
 * @var $notice string|null
 */
use skeeks\cms\backend\widgets\BackendSurfaceWidget;
use skeeks\cms\ceramic3d\models\Ceramic3dProjectItem;
use yii\helpers\Html;

$rows = '';
foreach ($items as $item) {
    $product = $item->productElement;
    $productCell = $product
        ? Html::a(Html::encode($product->name), ['/cms/admin-cms-content-element/update', 'content_id' => $product->content_id, 'pk' => $product->id], ['data-pjax' => 0, 'target' => '_blank'])
            .Html::tag('div', '#'.$product->id.($product->active === 'Y' ? '' : ' · не активен'), ['class' => 'sx-collection-cell__secondary'])
        : Html::tag('span', '—', ['class' => 'sx-collection-cell__secondary']);

    $form = Html::beginForm(['items', 'pk' => $project->id], 'post', ['data-pjax' => 0, 'style' => 'display:flex; gap:.5rem; align-items:center; flex-wrap:wrap;'])
        .Html::hiddenInput('item_id', $item->id)
        .Html::textInput('product', '', [
            'placeholder' => 'id или артикул товара',
            'aria-label' => 'Товар сайта для позиции '.$item->vendor_code,
            'class' => 'form-control form-control-sm',
            'style' => 'max-width: 12rem;',
        ])
        .Html::submitButton('Привязать', ['class' => 'sx-button sx-button--secondary', 'name' => 'do', 'value' => 'bind'])
        .($item->match_method === Ceramic3dProjectItem::MATCH_MANUAL
            ? Html::submitButton('По артикулу', ['class' => 'sx-button sx-button--secondary', 'name' => 'do', 'value' => 'auto', 'title' => 'Вернуть автоматическое сопоставление по артикулу'])
            : '')
        .Html::endForm();

    $rows .= Html::tag('tr',
        Html::tag('td', Html::encode($item->name)
            .Html::tag('div', Html::encode(trim($item->manufacturer_name.' · '.$item->collection_name, ' ·')), ['class' => 'sx-collection-cell__secondary']))
        .Html::tag('td', Html::encode($item->vendor_code))
        .Html::tag('td', (int)$item->quantity, ['style' => 'text-align:right'])
        .Html::tag('td', $productCell)
        .Html::tag('td', Html::encode($item->matchText))
        .Html::tag('td', $form)
    );
}

$table = Html::tag('div', Html::tag('table',
    Html::tag('thead', Html::tag('tr',
        Html::tag('th', 'Позиция в Ceramic3D').Html::tag('th', 'Артикул').Html::tag('th', 'Кол-во', ['style' => 'text-align:right'])
        .Html::tag('th', 'Товар сайта').Html::tag('th', 'Привязка').Html::tag('th', 'Изменить привязку')
    )).Html::tag('tbody', $rows ?: Html::tag('tr', Html::tag('td', 'Состав проекта пуст.', ['colspan' => 6]))),
    ['class' => 'table table-sm']
), ['style' => 'overflow-x:auto']);

$messages = '';
if ($notice) {
    $messages .= Html::tag('p', Html::encode($notice), ['class' => 'text-success', 'role' => 'status']);
}
if ($error) {
    $messages .= Html::tag('p', Html::encode($error), ['class' => 'text-danger', 'role' => 'alert']);
}

echo BackendSurfaceWidget::widget([
    'title' => $project->title,
    'hint' => 'Плитка найдена на сайте: '.(int)$project->items_matched.' из '.(int)$project->items_total.'. Позиции сопоставляются по артикулу производителя; привязка вручную синхронизацией не меняется. Пустое поле и «Привязать» — позиция без товара на сайте.',
    'content' => $messages.$table,
]);
