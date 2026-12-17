<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d;

use skeeks\cms\models\CmsContent;
use skeeks\cms\models\CmsSite;
use skeeks\cms\models\CmsTree;

/**
 * Подготовка сайта к решению: вид контента «Готовые проекты» и раздел сайта.
 *
 * Повторный вызов ничего не дублирует: находит то, что уже создано.
 * Настройки решения сохраняются на том уровне, который правит админка этого
 * сайта (умение, component-settings.md).
 */
class Installer
{
    const CONTENT_CODE = 'ceramic3d-project';
    const TREE_CODE = 'gotovye-proekty';
    const TREE_VIEW = 'ceramic3d-projects';

    /**
     * @return array{content: CmsContent, tree: CmsTree, created: string[]}
     */
    public function install(CmsSite $site, Ceramic3dComponent $settings): array
    {
        $created = [];
        $tx = \Yii::$app->db->beginTransaction();
        try {
            $content = $settings->getCmsContent() ?: CmsContent::findOne(['code' => self::CONTENT_CODE]);
            if (!$content) {
                $content = new CmsContent([
                    'name' => 'Готовые проекты',
                    'name_one' => 'Проект',
                    'name_meny' => 'Готовые проекты',
                    'code' => self::CONTENT_CODE,
                    'description' => 'Проекты из галереи Ceramic3D: панорамы 360°, рендеры и плитка проекта. Загружаются решением «Готовые проекты Ceramic3D».',
                    'is_have_page' => 1,
                    'is_active' => 1,
                    'is_allow_change_tree' => 1,
                    'index_for_search' => 'Y',
                ]);
                if (!$content->save()) {
                    throw new \RuntimeException('Вид контента не создан: '.implode('; ', $content->getFirstErrors()));
                }
                $created[] = 'вид контента «Готовые проекты»';
            }

            $tree = $settings->getCmsTree();
            if (!$tree || (int)$tree->cms_site_id !== (int)$site->id) {
                $root = CmsTree::find()->andWhere(['cms_site_id' => (int)$site->id, 'level' => 0])->orderBy(['id' => SORT_ASC])->one();
                if (!$root) {
                    throw new \RuntimeException('У сайта нет главного раздела.');
                }
                $tree = CmsTree::find()->andWhere(['cms_site_id' => (int)$site->id, 'pid' => (int)$root->id, 'code' => self::TREE_CODE])->one();
                if (!$tree) {
                    $tree = new CmsTree([
                        'name' => 'Готовые проекты',
                        'code' => self::TREE_CODE,
                        'view_file' => self::TREE_VIEW,
                    ]);
                    if (!$tree->appendTo($root)->save()) {
                        throw new \RuntimeException('Раздел не создан: '.implode('; ', $tree->getFirstErrors()));
                    }
                    $created[] = 'раздел «Готовые проекты»';
                }
            }

            $default = $site->is_default;
            $settings->override = $default ? Ceramic3dComponent::OVERRIDE_DEFAULT : Ceramic3dComponent::OVERRIDE_SITE;
            $settings->cms_content_id = (int)$content->id;
            $settings->cms_tree_id = (int)$tree->id;
            if (!$settings->save(true, ['cms_content_id', 'cms_tree_id'])) {
                throw new \RuntimeException('Настройки не сохранены: '.implode('; ', $settings->getFirstErrors()));
            }
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }

        return ['content' => $content, 'tree' => $tree, 'created' => $created];
    }
}
