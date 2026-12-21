(function (wp, tag) {
	'use strict';

	const { createElement: el, Fragment } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, SelectControl, Placeholder, ExternalLink } = wp.components;
	const { decodeEntities } = wp.htmlEntities;
	const displays = ['cards', 'list', 'headlines'];

	wp.blocks.registerBlockType('msc/hub-articles', {
		apiVersion: 3,
		title: 'Tagged Articles',
		description: 'Automatically show the latest published articles with this tag.',
		icon: 'tag',
		category: 'widgets',
		attributes: { display: { type: 'string', enum: displays, default: 'cards' } },
		supports: { html: false, multiple: false, reusable: false },
		edit({ attributes, setAttributes }) {
			const display = attributes.display;
			const props = useBlockProps();
			return el(Fragment, null,
				el(InspectorControls, null,
					el(PanelBody, { title: 'Tagged Articles' },
						el(SelectControl, {
							label: 'Article layout',
							value: display,
							options: [
								{ label: 'Cards', value: 'cards' },
								{ label: 'List', value: 'list' },
								{ label: 'Headlines only', value: 'headlines' }
							],
							onChange: value => setAttributes({ display: value }),
							__next40pxDefaultSize: true, __nextHasNoMarginBottom: true
						})
					)
				),
				el('div', props,
					el(Placeholder, { icon: 'tag', label: 'Tagged Articles',
						instructions: tag.name ? 'Preview of the latest articles tagged “' + decodeEntities(tag.name) + '”.' : 'This tag no longer exists.' },
						el('div', { style: {
							width: '100%', display: 'grid', gap: '12px',
							gridTemplateColumns: display === 'cards' ? 'repeat(auto-fit, minmax(min(100%, 185px), 1fr))' : '1fr'
						} },
						tag.stories.length ? tag.stories.map((story, key) =>
							el('div', { key, style: { display: display === 'list' ? 'flex' : 'block', gap: '12px', overflowWrap: 'anywhere' } },
								display !== 'headlines' && story.image && el('img', {
									alt: '', src: story.image, style: { width: display === 'list' ? '27%' : '100%', aspectRatio: '16 / 9', objectFit: 'cover', alignSelf: 'start' }
								}),
								el('div', null,
									display !== 'headlines' && el('small', { style: { display: 'block' } }, decodeEntities(story.date)),
									el('strong', null, decodeEntities(story.title))
								)
							)
						) : 'Published articles will appear here automatically.')
					)
				)
			);
		},
		save: () => null
	});

	wp.plugins.registerPlugin('msc-hub-page', {
		render: () => el(wp.editor.PluginDocumentSettingPanel, { name: 'msc-hub', title: 'Hub Page', icon: 'tag' },
			el('p', null, tag.name ? 'Publish to replace the first page of this tag archive. Switch to draft to restore its standard layout.' : 'The original tag has been removed.'),
			tag.url && el('p', null, el(ExternalLink, { href: tag.url }, 'View tag — ' + decodeEntities(tag.name))),
			el('a', { href: tag.manage }, 'Manage Hub Pages'))
	});
})(window.wp, window.mscHubTag);
