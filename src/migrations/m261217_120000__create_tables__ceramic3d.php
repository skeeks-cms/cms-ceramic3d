<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

use skeeks\cms\db\RepeatableMigrationTrait;
use yii\db\Migration;
use yii\db\Query;

/**
 * Таблицы решения «Готовые проекты из Ceramic3D».
 *
 * Проект — элемент контента; `ceramic3d_project` — его расширение с тем же id
 * (по образцу `shop_product`), удаляется вместе с элементом. Медиа, состав,
 * исключённые проекты и курсор чтения галереи — свои таблицы пакета.
 *
 * Каждый шаг выполняется, только если его результата ещё нет: прерванный
 * прогон продолжается, повторный ничего не меняет. Откат отказывается, пока
 * в таблицах есть данные.
 */
class m261217_120000__create_tables__ceramic3d extends Migration
{
    use RepeatableMigrationTrait;

    public function safeUp()
    {
        $options = $this->db->driverName === 'mysql' ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB' : null;

        $t = '{{%ceramic3d_project}}';
        $this->createTableIfMissing($t, [
            'id' => $this->integer()->notNull()->comment('= cms_content_element.id'),
            'cms_site_id' => $this->integer()->notNull(),
            'gallery_id' => $this->char(36)->notNull()->comment('Проект галереи Ceramic3D'),
            'project_id' => $this->char(36)->notNull()->comment('Проект Ceramic3D'),
            'number' => $this->string(32)->null()->comment('Номер в галерее'),
            'status' => $this->string(16)->notNull()->comment('pending / published / hidden'),
            'is_exportable' => $this->tinyInteger(1)->notNull()->defaultValue(0),
            'revision' => $this->char(36)->null()->comment('Применённая ревизия проекта галереи'),
            'room_type' => $this->string(64)->null(),
            'room_type_name' => $this->string(255)->null(),
            'source_name' => $this->string(255)->null()->comment('Название из Ceramic3D, записанное в элемент последним'),
            'is_hidden' => $this->tinyInteger(1)->notNull()->defaultValue(0)->comment('Скрыт вручную (например, дубль): синхронизация не показывает'),
            'items_total' => $this->integer()->notNull()->defaultValue(0),
            'items_matched' => $this->integer()->notNull()->defaultValue(0),
            'synced_at' => $this->integer()->null(),
            'created_at' => $this->integer()->null(),
            'updated_at' => $this->integer()->null(),
            'PRIMARY KEY ([[id]])',
        ], $options);
        $this->createIndexIfMissing('ceramic3d_project__site_gallery', $t, ['cms_site_id', 'gallery_id'], true);
        $this->createIndexIfMissing('ceramic3d_project__project_id', $t, 'project_id');
        $this->createIndexIfMissing('ceramic3d_project__room_type', $t, ['cms_site_id', 'room_type']);
        $this->addForeignKeyIfMissing('ceramic3d_project__element', $t, 'id', '{{%cms_content_element}}', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKeyIfMissing('ceramic3d_project__site', $t, 'cms_site_id', '{{%cms_site}}', 'id', 'CASCADE', 'CASCADE');

        $t = '{{%ceramic3d_project_media}}';
        $this->createTableIfMissing($t, [
            'id' => $this->primaryKey(),
            'ceramic3d_project_id' => $this->integer()->notNull(),
            'kind' => $this->string(16)->notNull()->comment('cover / photo / pano'),
            'priority' => $this->integer()->notNull()->defaultValue(0),
            'source_url' => $this->string(1024)->notNull(),
            'source_hash' => $this->char(40)->notNull()->comment('sha1(source_url)'),
            'source_etag' => $this->string(128)->null()->comment('ETag файла у Ceramic3D: если не изменился, файл не скачивается заново'),
            'storage_file_id' => $this->integer()->null(),
            'pitch' => $this->double()->null(),
            'yaw' => $this->double()->null(),
            'created_at' => $this->integer()->null(),
            'updated_at' => $this->integer()->null(),
        ], $options);
        $this->createIndexIfMissing('ceramic3d_project_media__source', $t, ['ceramic3d_project_id', 'kind', 'source_hash'], true);
        $this->createIndexIfMissing('ceramic3d_project_media__storage_file', $t, 'storage_file_id');
        $this->addForeignKeyIfMissing('ceramic3d_project_media__project', $t, 'ceramic3d_project_id', '{{%ceramic3d_project}}', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKeyIfMissing('ceramic3d_project_media__storage_file', $t, 'storage_file_id', '{{%cms_storage_file}}', 'id', 'SET NULL', 'CASCADE');

        $t = '{{%ceramic3d_project_item}}';
        $this->createTableIfMissing($t, [
            'id' => $this->primaryKey(),
            'ceramic3d_project_id' => $this->integer()->notNull(),
            'source_item_id' => $this->char(36)->notNull(),
            'priority' => $this->integer()->notNull()->defaultValue(0),
            'name' => $this->string(255)->notNull()->defaultValue(''),
            'vendor_code' => $this->string(255)->notNull()->defaultValue('')->comment('Артикул производителя'),
            'manufacturer_name' => $this->string(255)->null(),
            'collection_name' => $this->string(255)->null(),
            'quantity' => $this->integer()->notNull()->defaultValue(0)->comment('Количество в проекте (count)'),
            'area' => $this->double()->null(),
            'preview_url' => $this->string(1024)->null(),
            'shop_product_id' => $this->integer()->null()->comment('Товар сайта'),
            'match_method' => $this->string(16)->null()->comment('sku — по артикулу, manual — вручную'),
            'match_count' => $this->integer()->notNull()->defaultValue(0)->comment('Сколько товаров нашлось по артикулу'),
            'created_at' => $this->integer()->null(),
            'updated_at' => $this->integer()->null(),
        ], $options);
        $this->createIndexIfMissing('ceramic3d_project_item__source', $t, ['ceramic3d_project_id', 'source_item_id'], true);
        $this->createIndexIfMissing('ceramic3d_project_item__vendor_code', $t, 'vendor_code');
        $this->createIndexIfMissing('ceramic3d_project_item__shop_product', $t, 'shop_product_id');
        $this->addForeignKeyIfMissing('ceramic3d_project_item__project', $t, 'ceramic3d_project_id', '{{%ceramic3d_project}}', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKeyIfMissing('ceramic3d_project_item__shop_product', $t, 'shop_product_id', '{{%shop_product}}', 'id', 'SET NULL', 'CASCADE');

        $t = '{{%ceramic3d_excluded}}';
        $this->createTableIfMissing($t, [
            'id' => $this->primaryKey(),
            'cms_site_id' => $this->integer()->notNull(),
            'gallery_id' => $this->char(36)->notNull(),
            'number' => $this->string(32)->null(),
            'name' => $this->string(255)->null(),
            'created_by' => $this->integer()->null(),
            'created_at' => $this->integer()->null(),
        ], $options);
        $this->createIndexIfMissing('ceramic3d_excluded__site_gallery', $t, ['cms_site_id', 'gallery_id'], true);
        $this->addForeignKeyIfMissing('ceramic3d_excluded__site', $t, 'cms_site_id', '{{%cms_site}}', 'id', 'CASCADE', 'CASCADE');
        $this->addForeignKeyIfMissing('ceramic3d_excluded__created_by', $t, 'created_by', '{{%cms_user}}', 'id', 'SET NULL', 'CASCADE');

        $t = '{{%ceramic3d_sync_state}}';
        $this->createTableIfMissing($t, [
            'id' => $this->primaryKey(),
            'cms_site_id' => $this->integer()->notNull(),
            'last_revision' => $this->char(36)->null()->comment('Курсор чтения галереи'),
            'key_fingerprint' => $this->string(32)->null()->comment('Отпечаток ключа API, к которому относится курсор'),
            'last_success_at' => $this->integer()->null(),
            'created_at' => $this->integer()->null(),
            'updated_at' => $this->integer()->null(),
        ], $options);
        $this->createIndexIfMissing('ceramic3d_sync_state__site', $t, 'cms_site_id', true);
        $this->addForeignKeyIfMissing('ceramic3d_sync_state__site', $t, 'cms_site_id', '{{%cms_site}}', 'id', 'CASCADE', 'CASCADE');
    }

    public function safeDown()
    {
        $checks = [];
        foreach ([
            'проекты Ceramic3D' => '{{%ceramic3d_project}}',
            'исключённые проекты' => '{{%ceramic3d_excluded}}',
        ] as $label => $table) {
            $checks[$label] = $this->hasTable($table) ? (new Query())->from($table) : null;
        }
        $this->refuseRollbackWithData($checks);

        $this->dropTableIfExists('{{%ceramic3d_sync_state}}');
        $this->dropTableIfExists('{{%ceramic3d_excluded}}');
        $this->dropTableIfExists('{{%ceramic3d_project_item}}');
        $this->dropTableIfExists('{{%ceramic3d_project_media}}');
        $this->dropTableIfExists('{{%ceramic3d_project}}');
    }
}
