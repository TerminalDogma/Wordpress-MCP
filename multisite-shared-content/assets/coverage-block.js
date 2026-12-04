(function (wp) {
	'use strict';
	const {createElement: el, useState} = wp.element;
	const {ComboboxControl} = wp.components;
	const {useBlockProps} = wp.blockEditor;
	const {useSelect} = wp.data;
	wp.blocks.registerBlockType('msc/coverage-timeline', {
		title: 'Coverage Timeline',
		icon: 'list-view',
		category: 'widgets',
		attributes: {id: {type: 'integer', default: 0}},
		edit({attributes, setAttributes}) {
			const [filter, setFilter] = useState('');
			const {topics, selected} = useSelect(select => {
				const core = select('core');
				const topics = core.getEntityRecords('postType', 'msc_coverage', {
					per_page: 30, status: 'publish', search: filter, _fields: 'id,title,content.protected'
				});
				const selected = attributes.id ? core.getEntityRecord('postType', 'msc_coverage', attributes.id) : null;
				return {topics, selected};
			}, [filter, attributes.id]);
			const options = (topics || []).filter(topic => !topic.content?.protected).map(topic => ({
				value: String(topic.id), label: wp.htmlEntities.decodeEntities(topic.title.rendered)
			}));
			if (selected && !selected.content?.protected && selected.status === 'publish' && !options.some(option => option.value === String(selected.id))) {
				options.unshift({value: String(selected.id), label: wp.htmlEntities.decodeEntities(selected.title.rendered)});
			}
			return el('div', useBlockProps(), el(ComboboxControl, {
				label: 'Published coverage timeline',
				help: 'Shows the latest three selected stories and links to the full timeline.',
				options,
				value: attributes.id ? String(attributes.id) : null,
				onFilterValueChange: setFilter,
				onChange: value => setAttributes({id: Number(value) || 0})
			}));
		},
		save: () => null
	});
})(window.wp);
