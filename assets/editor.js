/* CartMuse Free. GPL-2.0-or-later. */
(function (blocks, blockEditor, element, renderer, i18n) {
  'use strict';
  blocks.registerBlockType('leosearch/search', {
    apiVersion: 3,
    title: i18n.__('CartMuse Product Search', 'leosearch-ai-search-shopping-assistant-for-woocommerce'),
    icon: 'search',
    category: 'widgets',
    supports: { html: false },
    edit: function () { return element.createElement('div', blockEditor.useBlockProps(), element.createElement(renderer.default || renderer, { block: 'leosearch/search' })); },
    save: function () { return null; }
  });
})(window.wp.blocks, window.wp.blockEditor, window.wp.element, window.wp.serverSideRender, window.wp.i18n);
