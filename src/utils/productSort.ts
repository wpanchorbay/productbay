import { DataSource, SourceType } from '@/types';
import { __ } from '@wordpress/i18n';

/**
 * Product order choices of the table builder.
 *
 * Mirrors `app/Data/ProductSort.php`: on a hand-picked table `date` means the
 * picked order, and `published` means the publish date.
 */
export type SortChoice =
	| 'picked'
	| 'newest'
	| 'oldest'
	| 'title-asc'
	| 'title-desc'
	| 'price-asc'
	| 'price-desc'
	| 'popularity';

export const getSortOptions = (type: SourceType): { value: SortChoice; label: string }[] => {
	const options: { value: SortChoice; label: string }[] = [
		{ value: 'newest', label: __('Newest published', 'productbay') },
		{ value: 'oldest', label: __('Oldest published', 'productbay') },
		{ value: 'title-asc', label: __('Name: A to Z', 'productbay') },
		{ value: 'title-desc', label: __('Name: Z to A', 'productbay') },
		{ value: 'price-asc', label: __('Price: low to high', 'productbay') },
		{ value: 'price-desc', label: __('Price: high to low', 'productbay') },
		{ value: 'popularity', label: __('Popularity', 'productbay') },
	];

	// Not written as a conditional spread: once minified, `make-pot` cannot
	// parse that and silently drops every string in the bundle.
	if (type === 'specific') {
		options.unshift({ value: 'picked', label: __('Picked order', 'productbay') });
	}

	return options;
};

/** The choice a stored sort setting stands for. */
export const getSortChoice = (
	sort: DataSource['sort'] | undefined,
	type: SourceType
): SortChoice => {
	const direction = sort?.order === 'ASC' ? 'asc' : 'desc';

	switch (sort?.orderBy) {
		case 'title':
			return `title-${direction}`;
		case 'price':
			return `price-${direction}`;
		case 'popularity':
			return 'popularity';
		case 'published':
			return direction === 'asc' ? 'oldest' : 'newest';
		case 'date':
			if (type !== 'specific') {
				return direction === 'asc' ? 'oldest' : 'newest';
			}
			return 'picked';
		default:
			return type === 'specific' ? 'picked' : 'newest';
	}
};

/** The sort setting to store for a choice. */
export const getSortSetting = (choice: SortChoice, type: SourceType): DataSource['sort'] => {
	// `date` stays the stored value elsewhere, so the default is unchanged.
	const dateField = type === 'specific' ? 'published' : 'date';

	switch (choice) {
		case 'picked':
			return { orderBy: 'date', order: 'DESC' };
		case 'newest':
			return { orderBy: dateField, order: 'DESC' };
		case 'oldest':
			return { orderBy: dateField, order: 'ASC' };
		case 'title-asc':
			return { orderBy: 'title', order: 'ASC' };
		case 'title-desc':
			return { orderBy: 'title', order: 'DESC' };
		case 'price-asc':
			return { orderBy: 'price', order: 'ASC' };
		case 'price-desc':
			return { orderBy: 'price', order: 'DESC' };
		case 'popularity':
			return { orderBy: 'popularity', order: 'DESC' };
	}
};
