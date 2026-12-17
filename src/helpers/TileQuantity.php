<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d\helpers;

/**
 * Сколько товара сайта нужно на проект.
 *
 * Ceramic3D даёт количество плитки в штуках. Магазин продаёт её в своей
 * единице (м², шт.) кратно `measure_ratio`, а соотношения единиц хранит в
 * `measure_matches_jsondata`: код единицы => сколько базовых единиц товара в
 * одной такой (у плитки в м²: «796» шт. = 0,36 м², «778» уп. = 1,44 м²).
 *
 * штуки × базовых единиц на штуку → вверх до целого шага продажи
 * (упаковка, если она задана, иначе measure_ratio). Без соотношения «штука»
 * для товара не в штуках посчитать нельзя — null, и сумма проекта не
 * показывается (решение владельца 17.12.2026).
 */
class TileQuantity
{
    const PIECE = '796';
    const PACKAGE = '778';

    /**
     * @return array{base: float, packs: int|null, step: float}|null
     */
    public static function calc(int $pieces, string $measureCode, $measureRatio, array $matches): ?array
    {
        if ($pieces <= 0) {
            return null;
        }
        $ratio = (float)$measureRatio > 0 ? (float)$measureRatio : 1.0;
        if ($measureCode === self::PIECE) {
            $base = (float)$pieces;
        } else {
            $perPiece = isset($matches[self::PIECE]) ? (float)$matches[self::PIECE] : 0.0;
            if ($perPiece <= 0) {
                return null;
            }
            $base = $pieces * $perPiece;
        }
        $pack = isset($matches[self::PACKAGE]) && (float)$matches[self::PACKAGE] > 0 ? (float)$matches[self::PACKAGE] : null;
        $step = $pack ?: $ratio;
        $count = (int)ceil(round($base / $step, 6));
        $count = max(1, $count);

        return [
            'base' => round($count * $step, 4),
            'packs' => $pack ? $count : null,
            'step' => $step,
            'need' => round($base, 4),
        ];
    }
}
