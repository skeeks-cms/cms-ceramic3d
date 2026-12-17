<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\sync;

use skeeks\cms\ceramic3d\models\Ceramic3dProject;
use skeeks\cms\ceramic3d\models\Ceramic3dProjectItem;
use yii\db\Query;

/**
 * Сопоставление позиций проектов с товарами сайта.
 *
 * Только по артикулу производителя: `vendor_code` Ceramic3D = `shop_product.brand_sku`
 * товара того же сайта (коллекция в Ceramic3D бывает указана неверно, по ней
 * не сопоставляем). Если по артикулу нашлось несколько товаров, берётся
 * активный, затем с меньшим id; число найденных сохраняется для админки.
 * Позиции, привязанные вручную, не меняются.
 */
class ProductMatcher
{
    /** Артикулы библиотечных моделей Ceramic3D: на сайте их нет. */
    public static function isMatchable(string $vendorCode): bool
    {
        $vendorCode = trim($vendorCode);

        return $vendorCode !== '' && strpos($vendorCode, '$c3d') !== 0;
    }

    public static function normalize(string $vendorCode): string
    {
        return mb_strtolower(trim($vendorCode));
    }

    /**
     * Товары сайта по артикулам.
     *
     * @return array нормализованный артикул => [id, ...] (лучший первым)
     */
    public function findProducts(int $siteId, array $vendorCodes): array
    {
        $codes = [];
        foreach ($vendorCodes as $code) {
            if (self::isMatchable((string)$code)) {
                $codes[trim((string)$code)] = true;
            }
        }
        $result = [];
        foreach (array_chunk(array_keys($codes), 500) as $chunk) {
            $rows = (new Query())
                ->select(['sp.id', 'sp.brand_sku', 'e.active'])
                ->from(['sp' => '{{%shop_product}}'])
                ->innerJoin(['e' => '{{%cms_content_element}}'], 'e.id = sp.id')
                ->andWhere(['e.cms_site_id' => $siteId, 'sp.brand_sku' => $chunk])
                ->orderBy(['e.active' => SORT_DESC, 'sp.id' => SORT_ASC])
                ->all();
            foreach ($rows as $row) {
                $result[self::normalize((string)$row['brand_sku'])][] = (int)$row['id'];
            }
        }

        return $result;
    }

    /**
     * Пересчитать автоматические привязки позиций (всего сайта или одного проекта)
     * и счётчики проектов.
     *
     * @return array{checked:int, changed:int}
     */
    public function rematch(int $siteId, ?int $projectId = null): array
    {
        $query = Ceramic3dProjectItem::find()->alias('i')
            ->innerJoin(['p' => Ceramic3dProject::tableName()], 'p.id = i.ceramic3d_project_id')
            ->andWhere(['p.cms_site_id' => $siteId])
            ->andWhere(['or', ['i.match_method' => null], ['!=', 'i.match_method', Ceramic3dProjectItem::MATCH_MANUAL]]);
        if ($projectId) {
            $query->andWhere(['p.id' => $projectId]);
        }

        $checked = 0;
        $changed = 0;
        foreach ($query->batch(500) as $items) {
            /** @var Ceramic3dProjectItem[] $items */
            $map = $this->findProducts($siteId, array_map(function ($item) { return $item->vendor_code; }, $items));
            foreach ($items as $item) {
                $checked++;
                $ids = self::isMatchable($item->vendor_code) ? ($map[self::normalize($item->vendor_code)] ?? []) : [];
                $productId = $ids ? $ids[0] : null;
                $method = $productId ? Ceramic3dProjectItem::MATCH_SKU : null;
                if ((int)$item->shop_product_id !== (int)$productId || $item->match_method !== $method || (int)$item->match_count !== count($ids)) {
                    $item->shop_product_id = $productId;
                    $item->match_method = $method;
                    $item->match_count = count($ids);
                    $item->save(false, ['shop_product_id', 'match_method', 'match_count', 'updated_at']);
                    $changed++;
                }
            }
        }
        $this->updateCounters($siteId, $projectId);

        return ['checked' => $checked, 'changed' => $changed];
    }

    /** Счётчики «плитка найдена: N из M» в списке проектов (только материалы производителей). */
    public function updateCounters(int $siteId, ?int $projectId = null): void
    {
        $items = Ceramic3dProjectItem::tableName();
        $condition = ['cms_site_id' => $siteId];
        if ($projectId) {
            $condition['id'] = $projectId;
        }
        $ids = (new Query())->select('id')->from(Ceramic3dProject::tableName())->andWhere($condition)->column();
        foreach (array_chunk($ids, 500) as $chunk) {
            $counts = (new Query())
                ->select([
                    'ceramic3d_project_id',
                    'total' => 'COUNT(*)',
                    'matched' => 'SUM(CASE WHEN shop_product_id IS NULL THEN 0 ELSE 1 END)',
                ])
                ->from($items)
                ->andWhere(['ceramic3d_project_id' => $chunk])
                // Плитка и другие материалы производителей, без мебели из библиотеки Ceramic3D.
                ->andWhere(['not like', 'vendor_code', '$c3d%', false])
                ->andWhere(['!=', 'vendor_code', ''])
                ->andWhere(['not', ['manufacturer_name' => null]])
                ->andWhere(['!=', 'manufacturer_name', ''])
                ->groupBy('ceramic3d_project_id')
                ->indexBy('ceramic3d_project_id')
                ->all();
            foreach ($chunk as $id) {
                Ceramic3dProject::updateAll([
                    'items_total' => (int)($counts[$id]['total'] ?? 0),
                    'items_matched' => (int)($counts[$id]['matched'] ?? 0),
                ], ['id' => $id]);
            }
        }
    }

    /**
     * Ручная привязка: товар по id или артикулу; пусто — «нет на сайте».
     *
     * @throws \InvalidArgumentException с текстом для администратора
     */
    public function bindManually(Ceramic3dProjectItem $item, string $productRef): void
    {
        $productRef = trim($productRef);
        $siteId = (int)$item->project->cms_site_id;
        $productId = null;
        if ($productRef !== '') {
            $query = (new Query())->select('sp.id')
                ->from(['sp' => '{{%shop_product}}'])
                ->innerJoin(['e' => '{{%cms_content_element}}'], 'e.id = sp.id')
                ->andWhere(['e.cms_site_id' => $siteId]);
            if (ctype_digit($productRef)) {
                $query->andWhere(['or', ['sp.id' => (int)$productRef], ['sp.brand_sku' => $productRef]]);
            } else {
                $query->andWhere(['sp.brand_sku' => $productRef]);
            }
            $ids = $query->orderBy(['e.active' => SORT_DESC, 'sp.id' => SORT_ASC])->limit(2)->column();
            if (!$ids) {
                throw new \InvalidArgumentException('Товар «'.$productRef.'» на этом сайте не найден.');
            }
            if (count($ids) > 1 && !ctype_digit($productRef)) {
                throw new \InvalidArgumentException('По артикулу «'.$productRef.'» найдено несколько товаров: укажите id товара.');
            }
            $productId = (int)$ids[0];
        }
        $item->shop_product_id = $productId;
        $item->match_method = Ceramic3dProjectItem::MATCH_MANUAL;
        $item->match_count = $productId ? 1 : 0;
        $item->save(false, ['shop_product_id', 'match_method', 'match_count', 'updated_at']);
        $this->updateCounters($siteId, (int)$item->ceramic3d_project_id);
    }

    /** Вернуть позицию к автоматической привязке по артикулу. */
    public function resetToAuto(Ceramic3dProjectItem $item): void
    {
        $item->match_method = null;
        $item->save(false, ['match_method', 'updated_at']);
        $this->rematch((int)$item->project->cms_site_id, (int)$item->ceramic3d_project_id);
    }
}
