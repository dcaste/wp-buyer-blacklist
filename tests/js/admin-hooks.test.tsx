import apiFetch from '@wordpress/api-fetch';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { useEntries } from '../../assets/admin/hooks/useEntries';
import { useEntryFilters } from '../../assets/admin/hooks/useEntryFilters';
import type { Entry } from '../../assets/admin/types';

jest.mock( '@wordpress/api-fetch', () => jest.fn().mockResolvedValue( [] ) );

globalThis.IS_REACT_ACT_ENVIRONMENT = true;

function renderHook< T >( hook: () => T ) {
	const result: { current: T | undefined } = { current: undefined };
	const container = document.createElement( 'div' );
	const root = createRoot( container );
	function Harness() {
		result.current = hook();
		return null;
	}
	return {
		result: result as { current: T },
		mount: async () => {
			await act( async () => {
				root.render( <Harness /> );
			} );
		},
		unmount: () => {
			act( () => {
				root.unmount();
			} );
		},
	};
}

test( 'useEntryFilters filters, sorts, and paginates entries independently', async () => {
	const entries: Entry[] = [
		{
			id: '1',
			match_type: 'email',
			value: 'alpha@example.com',
			reason: 'Chargeback',
			is_active: '1',
			created_at: '2026-01-01 00:00:00',
		},
		{
			id: '2',
			match_type: 'customer_id',
			value: '42',
			reason: 'Abuse',
			is_active: '0',
			created_at: '2026-01-02 00:00:00',
		},
		{
			id: '3',
			match_type: 'email',
			value: 'beta@example.com',
			reason: 'Fraud',
			is_active: '1',
			created_at: '2026-01-03 00:00:00',
		},
	];

	const harness = renderHook( () => useEntryFilters( entries, [], 2 ) );
	await harness.mount();

	expect( harness.result.current.pages ).toBe( 2 );
	expect( harness.result.current.pageEntries.map( ( e ) => e.id ) ).toEqual( [
		'3',
		'2',
	] );

	await act( async () => {
		harness.result.current.updateStatusFilter( 'inactive' );
	} );
	expect( harness.result.current.visibleEntries.map( ( e ) => e.id ) ).toEqual(
		[ '2' ]
	);

	await act( async () => {
		harness.result.current.reset();
		harness.result.current.toggleSort();
	} );
	expect( harness.result.current.pageEntries.map( ( e ) => e.id ) ).toEqual( [
		'1',
		'2',
	] );

	harness.unmount();
} );

test( 'useEntries loads entries and summary on mount', async () => {
	( apiFetch as jest.Mock ).mockImplementation(
		( { path }: { path: string } ) => {
			if ( path === '/wp-buyer-blacklist/v1/entry-summary' ) {
				return Promise.resolve( {
					total_entries: 1,
					active_entries: 1,
					inactive_entries: 0,
					blocked_attempts: 3,
				} );
			}
			return Promise.resolve( [
				{
					id: '1',
					match_type: 'email',
					value: 'buyer@example.com',
					reason: 'Fraud',
					is_active: '1',
					created_at: '2026-01-01 00:00:00',
				},
			] );
		}
	);
	const notify = jest.fn();
	const harness = renderHook( () => useEntries( notify ) );
	await harness.mount();

	expect( harness.result.current.entries ).toHaveLength( 1 );
	expect( harness.result.current.summary.blocked_attempts ).toBe( 3 );
	expect( notify ).not.toHaveBeenCalled();

	harness.unmount();
} );
