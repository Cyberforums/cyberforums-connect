(function (wp) {
	'use strict';

	if (!wp || !wp.blocks || !wp.element || !wp.blockEditor || !wp.components) {
		return;
	}

	var registerBlockType = wp.blocks.registerBlockType;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var SelectControl = wp.components.SelectControl;
	var RangeControl = wp.components.RangeControl;

	registerBlockType('cyberforums/feed', {
		apiVersion: 2,
		title: '赛博论坛帖子聚合',
		description: '展示赛博论坛指定板块或标签的公开帖子列表，带缓存与故障降级。',
		icon: 'format-chat',
		category: 'widgets',
		keywords: ['cyberforums', 'discourse', '论坛', '社区'],
		attributes: {
			title: {
				type: 'string',
				default: ''
			},
			category: {
				type: 'string',
				default: ''
			},
			tag: {
				type: 'string',
				default: ''
			},
			order: {
				type: 'string',
				default: 'latest'
			},
			limit: {
				type: 'number',
				default: 6
			}
		},
		edit: function (props) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = useBlockProps ? useBlockProps() : {};

			var orderLabels = {
				latest: '最新回复',
				top: '热门帖子',
				votes: '高票需求'
			};

			var summaryParts = [];
			summaryParts.push('板块：' + (attributes.category || '默认/全站'));
			if (attributes.tag) {
				summaryParts.push('标签：' + attributes.tag);
			}
			summaryParts.push('排序：' + (orderLabels[attributes.order] || '最新回复'));
			summaryParts.push('数量：' + String(attributes.limit || 6));

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: '聚合参数', initialOpen: true },
						el(TextControl, {
							label: '区块标题（可选）',
							value: attributes.title,
							onChange: function (value) {
								setAttributes({ title: value });
							}
						}),
						el(TextControl, {
							label: '板块标识（如 wordpress）',
							value: attributes.category,
							onChange: function (value) {
								setAttributes({ category: value });
							}
						}),
						el(TextControl, {
							label: '标签筛选（可选，如 bug）',
							value: attributes.tag,
							onChange: function (value) {
								setAttributes({ tag: value });
							}
						}),
						el(SelectControl, {
							label: '排序方式',
							value: attributes.order,
							options: [
								{ label: '最新回复', value: 'latest' },
								{ label: '热门帖子', value: 'top' },
								{ label: '高票需求', value: 'votes' }
							],
							onChange: function (value) {
								setAttributes({ order: value });
							}
						}),
						el(RangeControl, {
							label: '显示条数',
							value: attributes.limit,
							min: 1,
							max: 20,
							onChange: function (value) {
								setAttributes({ limit: Number(value) || 6 });
							}
						})
					)
				),
				el(
					'div',
					blockProps,
					el(
						'div',
						{ className: 'cf-connect-block-preview' },
						el(
							'p',
							{ className: 'cf-connect-block-preview-title' },
							attributes.title || '赛博论坛帖子聚合'
						),
						el(
							'p',
							{ className: 'cf-connect-block-preview-meta' },
							summaryParts.join(' · ')
						)
					)
				)
			);
		},
		save: function () {
			return null;
		}
	});
})(window.wp);
