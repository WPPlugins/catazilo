(function (wp) {
	'use strict';

	if (!wp || !wp.blocks || !wp.element) {
		return;
	}

	var el = wp.element.createElement;
	var ServerSideRender = wp.serverSideRender;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var RangeControl = wp.components.RangeControl;
	var TextControl = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var SelectControl = wp.components.SelectControl;
	var FormTokenField = wp.components.FormTokenField;
	var useSelect = wp.data.useSelect;
	var decode = wp.htmlEntities && wp.htmlEntities.decodeEntities ? wp.htmlEntities.decodeEntities : function (value) { return value; };
	var __ = wp.i18n.__;

	function sorts() {
		var options = [];
		var source = (window.cataziloBlocks && cataziloBlocks.sorts) || {};
		Object.keys(source).forEach(function (key) {
			options.push({ label: source[key], value: key });
		});
		if (!options.length) {
			options.push({ label: 'Newest first', value: 'date_desc' });
		}
		return options;
	}

	var config = window.cataziloBlocks || {};
	var postType = config.postType || 'catazilo_product';
	var categoryTaxonomy = config.categoryTaxonomy || 'catazilo_category';

	function products() {
		return useSelect(function (select) {
			return select('core').getEntityRecords('postType', postType, { per_page: 100, status: 'publish' }) || [];
		}, []);
	}

	function categories() {
		return useSelect(function (select) {
			return select('core').getEntityRecords('taxonomy', categoryTaxonomy, { per_page: 100, hide_empty: false }) || [];
		}, []);
	}

	var definitions = {};

	definitions['products-grid'] = {
		edit: function (props) {
			var attributes = props.attributes;
			var terms = categories();
			var categoryOptions = [{ label: __('All categories', 'catazilo'), value: '' }].concat(terms.map(function (term) {
				return { label: decode(term.name), value: term.slug };
			}));
			return el('div', {},
				el(InspectorControls, {},
					el(PanelBody, { title: __('Catalog', 'catazilo'), initialOpen: true },
						el(RangeControl, { label: __('Products', 'catazilo'), min: 1, max: 48, value: attributes.limit, onChange: function (value) { props.setAttributes({ limit: value }); } }),
						el(RangeControl, { label: __('Columns', 'catazilo'), min: 1, max: 6, value: attributes.columns, onChange: function (value) { props.setAttributes({ columns: value }); } }),
						el(SelectControl, { label: __('Category', 'catazilo'), value: attributes.category, options: categoryOptions, onChange: function (value) { props.setAttributes({ category: value }); } }),
						el(SelectControl, { label: __('Sorting', 'catazilo'), value: attributes.orderby, options: sorts(), onChange: function (value) { props.setAttributes({ orderby: value }); } }),
						el(ToggleControl, { label: __('Images', 'catazilo'), checked: attributes.showImage, onChange: function (value) { props.setAttributes({ showImage: value }); } }),
						el(ToggleControl, { label: __('Short descriptions', 'catazilo'), checked: attributes.showExcerpt, onChange: function (value) { props.setAttributes({ showExcerpt: value }); } }),
						el(ToggleControl, { label: __('Category labels', 'catazilo'), checked: attributes.showCategory, onChange: function (value) { props.setAttributes({ showCategory: value }); } }),
						el(ToggleControl, { label: __('Search and filters', 'catazilo'), checked: attributes.showToolbar, onChange: function (value) { props.setAttributes({ showToolbar: value }); } })
					)
				),
				el(ServerSideRender, { block: props.name, attributes: attributes })
			);
		},
		save: function () { return null; }
	};

	definitions['product-categories'] = {
		edit: function (props) {
			var attributes = props.attributes;
			return el('div', {},
				el(InspectorControls, {},
					el(PanelBody, { title: __('Categories', 'catazilo'), initialOpen: true },
						el(TextControl, { label: __('Parent slug or ID', 'catazilo'), value: attributes.parent, onChange: function (value) { props.setAttributes({ parent: value }); } }),
						el(RangeControl, { label: __('Columns', 'catazilo'), min: 1, max: 6, value: attributes.columns, onChange: function (value) { props.setAttributes({ columns: value }); } }),
						el(ToggleControl, { label: __('Show children', 'catazilo'), checked: attributes.showChildren, onChange: function (value) { props.setAttributes({ showChildren: value }); } }),
						el(ToggleControl, { label: __('Show images', 'catazilo'), checked: attributes.showImage, onChange: function (value) { props.setAttributes({ showImage: value }); } }),
						el(ToggleControl, { label: __('Show product count', 'catazilo'), checked: attributes.showCount, onChange: function (value) { props.setAttributes({ showCount: value }); } })
					)
				),
				el(ServerSideRender, { block: props.name, attributes: attributes })
			);
		},
		save: function () { return null; }
	};

	definitions['single-product'] = {
		edit: function (props) {
			var records = products();
			var options = [{ label: __('Select a product', 'catazilo'), value: 0 }].concat(records.map(function (product) {
				var title = product.title && product.title.rendered ? decode(product.title.rendered) : ('#' + product.id);
				return { label: title + ' (#' + product.id + ')', value: product.id };
			}));
			return el('div', {},
				el(InspectorControls, {},
					el(PanelBody, { title: __('Product', 'catazilo'), initialOpen: true },
						el(SelectControl, {
							label: __('Product', 'catazilo'),
							value: props.attributes.productId,
							options: options,
							onChange: function (value) { props.setAttributes({ productId: parseInt(value, 10) || 0 }); }
						})
					)
				),
				el(ServerSideRender, { block: props.name, attributes: props.attributes })
			);
		},
		save: function () { return null; }
	};

	definitions['featured-products'] = {
		edit: function (props) {
			var records = products();
			var labels = {};
			var suggestions = records.map(function (product) {
				var title = product.title && product.title.rendered ? decode(product.title.rendered) : ('#' + product.id);
				var label = title + ' (#' + product.id + ')';
				labels[label] = product.id;
				return label;
			});
			var selected = (props.attributes.ids || []).map(function (id) {
				var match = suggestions.find(function (label) { return labels[label] === id; });
				return match || ('#' + id);
			});
			return el('div', {},
				el(InspectorControls, {},
					el(PanelBody, { title: __('Products', 'catazilo'), initialOpen: true },
						el(FormTokenField, {
							label: __('Selected products', 'catazilo'),
							value: selected,
							suggestions: suggestions,
							onChange: function (tokens) {
								var ids = tokens.map(function (token) {
									if (labels[token]) {
										return labels[token];
									}
									var found = String(token).match(/#(\d+)/);
									return found ? parseInt(found[1], 10) : 0;
								}).filter(Boolean);
								props.setAttributes({ ids: ids });
							}
						}),
						el(RangeControl, { label: __('Columns', 'catazilo'), min: 1, max: 6, value: props.attributes.columns, onChange: function (value) { props.setAttributes({ columns: value }); } }),
						el(ToggleControl, { label: __('Images', 'catazilo'), checked: props.attributes.showImage, onChange: function (value) { props.setAttributes({ showImage: value }); } }),
						el(ToggleControl, { label: __('Short descriptions', 'catazilo'), checked: props.attributes.showExcerpt, onChange: function (value) { props.setAttributes({ showExcerpt: value }); } }),
						el(ToggleControl, { label: __('Category labels', 'catazilo'), checked: props.attributes.showCategory, onChange: function (value) { props.setAttributes({ showCategory: value }); } })
					)
				),
				el(ServerSideRender, { block: props.name, attributes: props.attributes })
			);
		},
		save: function () { return null; }
	};

	function placeholderEdit(message) {
		return function () {
			return el('p', { className: 'catazilo-editor-placeholder' }, message);
		};
	}

	definitions['catalog-single'] = {
		edit: placeholderEdit(__('Product page layout', 'catazilo')),
		save: function () { return null; }
	};

	definitions['catalog-archive'] = {
		edit: placeholderEdit(__('Product catalog layout', 'catazilo')),
		save: function () { return null; }
	};

	// Block metadata (title, attributes, supports) comes from the server registration.
	Object.keys(definitions).forEach(function (suffix) {
		var name = 'catazilo/' + suffix;
		if (wp.blocks.getBlockType(name)) {
			wp.blocks.unregisterBlockType(name);
		}
		wp.blocks.registerBlockType(name, definitions[suffix]);
	});
})(window.wp);
