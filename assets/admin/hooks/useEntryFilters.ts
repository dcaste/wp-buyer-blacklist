import { useCallback, useState } from '@wordpress/element';
import type { Entry } from '../types';
import { displayValue } from '../types';

const DEFAULT_PAGE_SIZE = 20;

export function useEntryFilters(
	entries: Entry[],
	selectedIds: number[],
	pageSize = DEFAULT_PAGE_SIZE
) {
	const [ page, setPage ] = useState( 1 );
	const [ query, setQuery ] = useState( '' );
	const [ typeFilter, setTypeFilter ] = useState( '' );
	const [ statusFilter, setStatusFilter ] = useState( '' );
	const [ sortDescending, setSortDescending ] = useState( true );

	const updateQuery = useCallback( ( next: string ) => {
		setQuery( next );
		setPage( 1 );
	}, [] );

	const updateTypeFilter = useCallback( ( next: string ) => {
		setTypeFilter( next );
		setPage( 1 );
	}, [] );

	const updateStatusFilter = useCallback( ( next: string ) => {
		setStatusFilter( next );
		setPage( 1 );
	}, [] );

	const resetPage = useCallback( () => {
		setPage( 1 );
	}, [] );

	const reset = useCallback( () => {
		setQuery( '' );
		setTypeFilter( '' );
		setStatusFilter( '' );
		setPage( 1 );
	}, [] );

	const toggleSort = useCallback( () => {
		setSortDescending( ( descending ) => ! descending );
	}, [] );

	const visibleEntries = (
		selectedIds.length
			? entries.filter( ( entry ) =>
					selectedIds.includes( Number( entry.id ) )
			  )
			: entries
	)
		.filter(
			( entry ) =>
				( ! typeFilter || entry.match_type === typeFilter ) &&
				( ! statusFilter ||
					( 'active' === statusFilter ) ===
						( '1' === entry.is_active ) ) &&
				`${ displayValue( entry ) } ${ entry.reason }`
					.toLowerCase()
					.includes( query.toLowerCase() )
		)
		.sort( ( first, second ) =>
			sortDescending
				? second.created_at.localeCompare( first.created_at )
				: first.created_at.localeCompare( second.created_at )
		);

	const pages = Math.max( 1, Math.ceil( visibleEntries.length / pageSize ) );
	// A filter change can leave fewer pages than the page shown, so never go past the last one.
	const currentPage = Math.min( page, pages );
	const pageEntries = visibleEntries.slice(
		( currentPage - 1 ) * pageSize,
		currentPage * pageSize
	);

	return {
		query,
		typeFilter,
		statusFilter,
		sortDescending,
		page,
		pages,
		currentPage,
		visibleEntries,
		pageEntries,
		setPage,
		resetPage,
		updateQuery,
		updateTypeFilter,
		updateStatusFilter,
		toggleSort,
		reset,
	};
}
