import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useState } from '@wordpress/element';
import type { Entry, NotifyFn, Summary } from '../types';
import { emptySummary } from '../types';

export function useEntries( notify: NotifyFn, onReload?: () => void ) {
	const [ entries, setEntries ] = useState< Entry[] >( [] );
	const [ summary, setSummary ] = useState< Summary >( emptySummary );

	const load = useCallback( () => {
		return Promise.all( [
			apiFetch< Entry[] >( {
				path: '/wp-buyer-blacklist/v1/email-entries',
			} ),
			apiFetch< Summary >( {
				path: '/wp-buyer-blacklist/v1/entry-summary',
			} ).catch( () => emptySummary ),
		] )
			.then( ( [ loaded, totals ] ) => {
				setEntries( loaded );
				setSummary( totals );
				onReload?.();
			} )
			.catch( ( error: { message: string } ) =>
				notify( error.message, { error: true } )
			);
	}, [ notify, onReload ] );

	const refresh = useCallback( async (): Promise< Entry[] > => {
		const [ refreshedEntries, totals ] = await Promise.all( [
			apiFetch< Entry[] >( {
				path: '/wp-buyer-blacklist/v1/email-entries',
			} ),
			apiFetch< Summary >( {
				path: '/wp-buyer-blacklist/v1/entry-summary',
			} ).catch( () => summary ),
		] );
		setEntries( refreshedEntries );
		setSummary( totals );
		return refreshedEntries;
	}, [ summary ] );

	useEffect( () => {
		void load();
	}, [ load ] );

	return {
		entries,
		summary,
		load,
		refresh,
	};
}
