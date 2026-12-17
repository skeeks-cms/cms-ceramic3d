<?php
/**
 * @link https://cms.skeeks.com/
 * @copyright Copyright (c) 2010 SkeekS
 * @license https://cms.skeeks.com/license/
 */

namespace skeeks\cms\ceramic3d;

use skeeks\cms\base\Component;
use skeeks\cms\ceramic3d\client\GalleryClient;
use skeeks\cms\models\CmsContent;
use skeeks\cms\models\CmsSite;
use skeeks\cms\models\CmsTree;
use skeeks\yii2\form\fields\BoolField;
use skeeks\yii2\form\fields\HtmlBlock;
use skeeks\yii2\form\fields\PasswordField;
use skeeks\yii2\form\fields\SelectField;
use yii\helpers\ArrayHelper;
use yii\helpers\Html;

/**
 * Настройки решения «Готовые проекты из Ceramic3D» (по сайту).
 *
 * Ключ API Ceramic3D вводится в админке и хранится только зашифрованным
 * (`api_key_encrypted`). Ключ шифрования — `params['cms-ceramic3d']['secretKey']`
 * или переменная окружения `CMS_CERAMIC3D_SECRET_KEY`; если их нет, он выводится
 * из `cookieValidationKey` сайта (HKDF с меткой «cms-ceramic3d»), чтобы решение
 * работало без правки конфигурации. Расшифрованный ключ получает только
 * HTTP-клиент галереи ({@see apiKey()}), он не попадает в атрибуты, форму,
 * журналы и тексты ошибок.
 *
 * @property-write string|null $secretKey
 * @property-write string|null $fallbackKeySource
 * @property string            $api_key только для формы: всегда пусто при чтении
 */
class Ceramic3dComponent extends Component
{
    const KEY_STATE_NONE = 'none';
    const KEY_STATE_OK = 'ok';
    const KEY_STATE_REENTER = 'reenter';
    const KEY_STATE_NO_CIPHER = 'no_cipher';

    const PANO_MEDIUM = 'medium';
    const PANO_LARGE = 'large';

    /** Метка назначения ключа, выведенного из cookieValidationKey. */
    const KDF_INFO = 'cms-ceramic3d';

    /** Значение cookieValidationKey по умолчанию в cms-basic: такой ключ не секрет. */
    const UNSAFE_FALLBACK_SOURCES = ['', 'skeeks'];

    /** @var int синхронизация по расписанию включена */
    public $is_sync_enabled = 1;

    /** @var string шифротекст ключа API (base64) */
    public $api_key_encrypted = '';

    /** @var string отпечаток ключа API: смена ключа начинает чтение галереи заново */
    public $api_key_fingerprint = '';

    /** @var int вид контента «Готовые проекты» */
    public $cms_content_id;

    /** @var int раздел сайта, в котором лежат проекты */
    public $cms_tree_id;

    /** @var int загружать и проекты «разрешён для выгрузки», а не только опубликованные */
    public $is_import_exportable = 0;

    /** @var string размер панорамы, который копируется на сайт */
    public $pano_size = self::PANO_MEDIUM;

    /** @var int сколько проектов показывать в виджете «Эта плитка в проектах» */
    public $product_widget_limit = 4;

    /** @var string|null */
    private $_secretKey;

    /** @var string|null */
    private $_fallbackKeySource;

    static public function descriptorConfig()
    {
        return array_merge(parent::descriptorConfig(), [
            'name' => 'Готовые проекты Ceramic3D',
        ]);
    }

    /** Идентификатор компонента приложения, из определения которого берутся секреты. */
    const APP_COMPONENT_ID = 'ceramic3d';

    public function init()
    {
        $this->inheritSecrets();
        parent::init();
    }

    /**
     * Страница настроек компонентов создаёт класс напрямую (`new $componentClassName()`),
     * без конфигурации приложения. Такой экземпляр берёт ключ шифрования из
     * определения компонента приложения, не создавая его.
     */
    protected function inheritSecrets(): void
    {
        if ($this->_secretKey !== null || $this->_fallbackKeySource !== null || !\Yii::$app) {
            return;
        }
        $definition = \Yii::$app->getComponents(true)[self::APP_COMPONENT_ID] ?? null;
        if ($definition instanceof self) {
            if ($definition !== $this) {
                $this->_secretKey = $definition->_secretKey;
                $this->_fallbackKeySource = $definition->_fallbackKeySource;
            }
            return;
        }
        if (is_array($definition)) {
            $this->setSecretKey($definition['secretKey'] ?? null);
            $this->setFallbackKeySource($definition['fallbackKeySource'] ?? null);
        }
    }

    public function setSecretKey($key): void
    {
        $key = is_string($key) ? trim($key) : '';
        $this->_secretKey = $key === '' ? null : $key;
    }

    public function setFallbackKeySource($value): void
    {
        $this->_fallbackKeySource = is_string($value) ? $value : null;
    }

    /**
     * Те же настройки другого сайта (задания, консоль): секреты конфигурации
     * переносятся, значения читаются заново для этого сайта.
     */
    public function forSite(CmsSite $site): self
    {
        $component = new static();
        $component->_secretKey = $this->_secretKey;
        $component->_fallbackKeySource = $this->_fallbackKeySource;
        $component->cmsSite = $site;
        $component->refresh();

        return $component;
    }

    public function rules()
    {
        return ArrayHelper::merge(parent::rules(), [
            [['is_sync_enabled', 'is_import_exportable'], 'boolean'],
            [['cms_content_id', 'cms_tree_id'], 'integer'],
            [['product_widget_limit'], 'integer', 'min' => 1, 'max' => 24],
            [['pano_size'], 'in', 'range' => [self::PANO_MEDIUM, self::PANO_LARGE]],
            [['api_key_encrypted', 'api_key_fingerprint'], 'string'],
            [['api_key'], 'string', 'max' => 200],
            [['api_key'], 'validateApiKey', 'skipOnEmpty' => false],
            [['cms_content_id'], 'exist', 'targetClass' => CmsContent::class, 'targetAttribute' => 'id', 'skipOnEmpty' => true],
            [['cms_tree_id'], 'exist', 'targetClass' => CmsTree::class, 'targetAttribute' => 'id', 'skipOnEmpty' => true],
        ]);
    }

    public function attributeLabels()
    {
        return ArrayHelper::merge(parent::attributeLabels(), [
            'api_key' => 'Ключ API Ceramic3D',
            'is_sync_enabled' => 'Загружать проекты по расписанию',
            'cms_content_id' => 'Вид контента проектов',
            'cms_tree_id' => 'Раздел сайта с проектами',
            'is_import_exportable' => 'Загружать и проекты «разрешён для выгрузки»',
            'pano_size' => 'Размер панорамы',
            'product_widget_limit' => 'Проектов в блоке «Эта плитка в проектах»',
        ]);
    }

    public function attributeHints()
    {
        return ArrayHelper::merge(parent::attributeHints(), [
            'api_key' => 'Ключ выдаёт Ceramic3D. Он хранится зашифрованным и после сохранения не показывается. Оставьте поле пустым, чтобы не менять сохранённый ключ.',
            'is_import_exportable' => 'По умолчанию на сайт попадают только проекты, опубликованные в галерее Ceramic3D.',
            'pano_size' => 'Средний размер (4096 точек по ширине) открывается на телефонах; большой (8192) чётче, но тяжелее и открывается не на всех устройствах.',
        ]);
    }

    public function getConfigFormFields()
    {
        return [
            'key_state' => [
                'class' => HtmlBlock::class,
                'content' => $this->renderKeyState(),
            ],
            'api_key' => [
                'class' => PasswordField::class,
                'elementOptions' => ['autocomplete' => 'new-password', 'value' => ''],
            ],
            'is_sync_enabled' => [
                'class' => BoolField::class,
                'allowNull' => false,
            ],
            'cms_content_id' => [
                'class' => SelectField::class,
                'items' => function () {
                    return ArrayHelper::map(CmsContent::find()->orderBy(['name' => SORT_ASC])->all(), 'id', function (CmsContent $content) {
                        return $content->name.' ('.$content->code.')';
                    });
                },
            ],
            'cms_tree_id' => [
                'class' => SelectField::class,
                'items' => function () {
                    return ArrayHelper::map(CmsTree::find()->andWhere(['cms_site_id' => $this->cmsSite ? $this->cmsSite->id : null])
                        ->andWhere(['level' => [1, 2]])->orderBy(['level' => SORT_ASC, 'priority' => SORT_ASC])->all(), 'id', function (CmsTree $tree) {
                        return str_repeat('— ', max(0, (int)$tree->level - 1)).$tree->name;
                    });
                },
            ],
            'is_import_exportable' => [
                'class' => BoolField::class,
                'allowNull' => false,
            ],
            'pano_size' => [
                'class' => SelectField::class,
                'items' => [
                    self::PANO_MEDIUM => 'Средний (4096 × 2160)',
                    self::PANO_LARGE => 'Большой (8192 × 4320)',
                ],
            ],
            'product_widget_limit',
        ];
    }

    /* ---------------- Ключ API ---------------- */

    /** Ввод в форме: только запись. */
    public function getApi_key(): string
    {
        return '';
    }

    public function setApi_key($value): void
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            return; // пустое поле не меняет сохранённый ключ
        }
        $this->_newApiKey = $value;
    }

    /** @var string|null новый ключ из формы до проверки */
    private $_newApiKey;

    public function validateApiKey($attribute)
    {
        if ($this->_newApiKey === null) {
            return;
        }
        if (!preg_match('/^[\x21-\x7e]{8,200}$/', $this->_newApiKey)) {
            $this->addError($attribute, 'Ключ должен состоять из латинских букв, цифр и знаков без пробелов.');
            return;
        }
        $cipherKey = $this->cipherKey();
        if ($cipherKey === null) {
            $this->addError($attribute, $this->noCipherMessage());
            return;
        }
        $this->api_key_encrypted = base64_encode(\Yii::$app->security->encryptByKey($this->_newApiKey, $cipherKey));
        $this->api_key_fingerprint = self::fingerprint($this->_newApiKey);
        $this->_newApiKey = null;
    }

    /**
     * Короткий отпечаток ключа: по нему видно смену ключа, сам ключ из него не восстановить.
     */
    public static function fingerprint(string $key): string
    {
        return substr(hash_hmac('sha256', $key, 'cms-ceramic3d:fingerprint'), 0, 16);
    }

    public function getKeyState(): string
    {
        if (!$this->api_key_encrypted) {
            return self::KEY_STATE_NONE;
        }
        if ($this->cipherKey() === null) {
            return self::KEY_STATE_NO_CIPHER;
        }

        return $this->decrypt() === null ? self::KEY_STATE_REENTER : self::KEY_STATE_OK;
    }

    /**
     * Расшифрованный ключ — только для HTTP-клиента галереи.
     *
     * @throws \RuntimeException с понятным текстом без ключа
     */
    public function apiKey(): string
    {
        switch ($this->getKeyState()) {
            case self::KEY_STATE_NONE:
                throw new \RuntimeException('Ключ API Ceramic3D не задан. Введите его в настройках решения.');
            case self::KEY_STATE_NO_CIPHER:
                throw new \RuntimeException($this->noCipherMessage());
            case self::KEY_STATE_REENTER:
                throw new \RuntimeException('Ключ API Ceramic3D нужно ввести заново: сохранённый ключ не расшифровывается (на сайте сменился ключ шифрования).');
        }

        return (string)$this->decrypt();
    }

    public function createClient(): GalleryClient
    {
        return new GalleryClient(['apiKey' => $this->apiKey()]);
    }

    /** Ключ шифрования: свой секрет сайта или выведенный из cookieValidationKey. */
    private function cipherKey(): ?string
    {
        if ($this->_secretKey !== null) {
            return $this->_secretKey;
        }
        $source = (string)$this->_fallbackKeySource;
        if (in_array($source, self::UNSAFE_FALLBACK_SOURCES, true)) {
            return null;
        }

        return hash_hkdf('sha256', $source, 32, self::KDF_INFO);
    }

    private function decrypt(): ?string
    {
        $cipherKey = $this->cipherKey();
        if ($cipherKey === null || !$this->api_key_encrypted) {
            return null;
        }
        $raw = base64_decode((string)$this->api_key_encrypted, true);
        if ($raw === false || $raw === '') {
            return null;
        }
        try {
            $plain = \Yii::$app->security->decryptByKey($raw, $cipherKey);
        } catch (\Throwable $e) {
            return null;
        }

        return ($plain === false || $plain === '') ? null : $plain;
    }

    private function noCipherMessage(): string
    {
        return 'Ключ API негде надёжно сохранить: на сайте не задан ключ шифрования. Задайте params[\'cms-ceramic3d\'][\'secretKey\'] или переменную окружения CMS_CERAMIC3D_SECRET_KEY, либо свой cookieValidationKey сайта.';
    }

    protected function renderKeyState(): string
    {
        switch ($this->getKeyState()) {
            case self::KEY_STATE_OK:
                $text = 'Ключ API сохранён и работает с шифрованием сайта.';
                $class = 'sx-collection-cell__secondary';
                break;
            case self::KEY_STATE_REENTER:
                $text = 'Ключ API нужно ввести заново: сохранённый ключ не расшифровывается, потому что на сайте сменился ключ шифрования.';
                $class = 'text-danger';
                break;
            case self::KEY_STATE_NO_CIPHER:
                $text = $this->noCipherMessage();
                $class = 'text-danger';
                break;
            default:
                $text = 'Ключ API ещё не задан: проекты не загружаются.';
                $class = 'text-warning';
        }

        return Html::tag('p', Html::encode($text), ['class' => $class, 'role' => 'status']);
    }

    /* ---------------- Прочее ---------------- */

    /** Решение готово к загрузке проектов. */
    public function getIsConfigured(): bool
    {
        return $this->cms_content_id && $this->cms_tree_id && $this->getKeyState() === self::KEY_STATE_OK;
    }

    public function getCmsContent(): ?CmsContent
    {
        return $this->cms_content_id ? CmsContent::findOne((int)$this->cms_content_id) : null;
    }

    public function getCmsTree(): ?CmsTree
    {
        return $this->cms_tree_id ? CmsTree::findOne((int)$this->cms_tree_id) : null;
    }
}
