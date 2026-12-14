import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type {
	AuditEvent,
	BlockedAttempt,
	BuyerContext,
	DetailsStatus,
	Entry,
	NotifyFn,
} from '../types';

export function useEntryDetails( notify: NotifyFn ) {
	const [ selectedEntry, setSelectedEntry ] = useState< Entry | null >(
		null
	);
	const [ events, setEvents ] = useState< AuditEvent[] >( [] );
	const [ attempts, setAttempts ] = useState< BlockedAttempt[] >( [] );
	const [ buyerContext, setBuyerContext ] = useState< BuyerContext | null >(
		null
	);
	const [ detailsStatus, setDetailsStatus ] =
		useState< DetailsStatus >( 'ready' );
	const [ detailsVersion, setDetailsVersion ] = useState( 0 );

	const inspect = useCallback( ( entry: Entry ) => {
		setSelectedEntry( entry );
		setEvents( [] );
		setAttempts( [] );
		setBuyerContext( null );
		setDetailsStatus( 'loading' );
		setDetailsVersion( ( version ) => version + 1 );
	}, [] );

	const clearSelection = useCallback( () => {
		setSelectedEntry( null );
		setBuyerContext( null );
		setEvents( [] );
		setAttempts( [] );
	}, [] );

	const refreshDetails = useCallback( ( entry: Entry ) => {
		setSelectedEntry( entry );
		setDetailsVersion( ( version ) => version + 1 );
	}, [] );

	const selectedId = selectedEntry?.id;
	useEffect( () => {
		if ( ! selectedId ) {
			return;
		}
		// Ignores responses for an entry that is no longer selected.
		let ignore = false;
		Promise.all( [
			apiFetch< AuditEvent[] >( {
				path: `/wp-buyer-blacklist/v1/email-entries/${ selectedId }`,
			} ),
			apiFetch< BlockedAttempt[] >( {
				path: `/wp-buyer-blacklist/v1/email-entries/${ selectedId }/blocked-attempts`,
			} ),
			apiFetch< BuyerContext >( {
				path: `/wp-buyer-blacklist/v1/email-entries/${ selectedId }/buyer-context`,
			} ),
		] )
			.then( ( [ auditEvents, blockedAttempts, context ] ) => {
				if ( ignore ) {
					return;
				}
				setEvents( auditEvents );
				setAttempts( blockedAttempts );
				setBuyerContext( context );
				setDetailsStatus( 'ready' );
			} )
			.catch( ( error: { message: string } ) => {
				if ( ignore ) {
					return;
				}
				setDetailsStatus( 'failed' );
				notify( error.message, { error: true, inDialog: true } );
			} );
		return () => {
			ignore = true;
		};
	}, [ selectedId, detailsVersion, notify ] );

	const detailsStatusText =
		'loading' === detailsStatus
			? __( 'Loading…', 'wp-buyer-blacklist' )
			: __(
					'This information could not be loaded.',
					'wp-buyer-blacklist'
			  );

	return {
		selectedEntry,
		events,
		attempts,
		buyerContext,
		detailsStatus,
		detailsStatusText,
		inspect,
		clearSelection,
		refreshDetails,
	};
}
