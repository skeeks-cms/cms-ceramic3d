/**
 * Панорамы проекта: [data-c3d-pano] с data-panos='[{"src":..,"yaw":..,"pitch":..,"title":..}]'.
 * Кнопки [data-c3d-pano-switch="N"] переключают панораму.
 */
(function () {
    'use strict';

    function init(root) {
        if (root.dataset.c3dReady || typeof window.pannellum === 'undefined') {
            return;
        }
        root.dataset.c3dReady = '1';
        var panos;
        try {
            panos = JSON.parse(root.dataset.panos || '[]');
        } catch (e) {
            return;
        }
        if (!panos.length) {
            return;
        }
        var stage = root.querySelector('[data-c3d-pano-stage]');
        var viewer = null;

        function show(index) {
            var pano = panos[index];
            if (!pano) {
                return;
            }
            if (viewer) {
                viewer.destroy();
            }
            viewer = window.pannellum.viewer(stage, {
                type: 'equirectangular',
                panorama: pano.src,
                autoLoad: !!root.dataset.autoload,
                preview: pano.preview || undefined,
                yaw: typeof pano.yaw === 'number' ? pano.yaw : 0,
                pitch: typeof pano.pitch === 'number' ? pano.pitch : 0,
                hfov: 100,
                showFullscreenCtrl: true,
                showZoomCtrl: true,
                mouseZoom: false,
                strings: {
                    loadButtonLabel: 'Посмотреть панораму 360°',
                    loadingLabel: 'Загрузка…',
                    bylineLabel: '',
                    noPanoramaError: 'Панорама не найдена.',
                    fileAccessError: 'Не удалось открыть панораму.',
                    malformedURLError: 'Неверный адрес панорамы.',
                    iOS8WebGLError: 'Браузер не умеет показывать панорамы.',
                    genericWebGLError: 'Браузер не поддерживает WebGL: панораму показать нельзя.',
                    textureSizeError: 'Панорама слишком большая для этого устройства.',
                    unknownError: 'Не удалось показать панораму.'
                }
            });
            root.querySelectorAll('[data-c3d-pano-switch]').forEach(function (button) {
                var active = parseInt(button.getAttribute('data-c3d-pano-switch'), 10) === index;
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
        }

        root.addEventListener('click', function (event) {
            var button = event.target.closest('[data-c3d-pano-switch]');
            if (!button || !root.contains(button)) {
                return;
            }
            event.preventDefault();
            root.dataset.autoload = '1';
            show(parseInt(button.getAttribute('data-c3d-pano-switch'), 10) || 0);
        });

        show(0);
    }

    function start() {
        document.querySelectorAll('[data-c3d-pano]').forEach(init);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
