import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { ImportHistory, ImportResult, NotifyFn } from '../types';

export function useImportExport( notify: NotifyFn ) {
	const [ importing, setImporting ] = useState( false );
	const [ importResult, setImportResult ] = useState< ImportResult | null >(
		null
	);
	const [ importHistory, setImportHistory ] = useState< ImportHistory[] >(
		[]
	);

	const loadImportHistory = useCallback( () => {
		return apiFetch< ImportHistory[] >( {
			path: '/wp-buyer-blacklist/v1/import-history',
		} )
			.then( setImportHistory )
			.catch( ( error: { message: string } ) =>
				notify( error.message, { error: true } )
			);
	}, [ notify ] );

	useEffect( () => {
		void loadImportHistory();
	}, [ loadImportHistory ] );

	const validateFile = useCallback(
		async ( file?: File ) => {
			if ( ! file ) {
				return;
			}
			if (
				file.size > 5 * 1024 * 1024 ||
				! file.name.toLowerCase().endsWith( '.csv' )
			) {
				notify(
					__(
						'Choose a CSV file no larger than 5 MB.',
						'wp-buyer-blacklist'
					),
					{ error: true }
				);
				return;
			}
			try {
				setImportResult(
					await apiFetch< ImportResult >( {
						path: '/wp-buyer-blacklist/v1/csv-import/validate',
						method: 'POST',
						data: { csv: await file.text(), filename: file.name },
					} )
				);
			} catch ( error: unknown ) {
				notify( ( error as { message: string } ).message, {
					error: true,
				} );
			}
		},
		[ notify ]
	);

	const confirmImport = useCallback( async () => {
		if ( ! importResult || importing ) {
			return;
		}
		setImporting( true );
		try {
			setImportResult(
				await apiFetch< ImportResult >( {
					path: '/wp-buyer-blacklist/v1/csv-import/confirm',
					method: 'POST',
					data: { token: importResult.token },
				} )
			);
			notify( __( 'CSV import completed.', 'wp-buyer-blacklist' ) );
			void loadImportHistory();
		} catch ( error: unknown ) {
			notify( ( error as { message: string } ).message, { error: true } );
		} finally {
			setImporting( false );
		}
	}, [ importResult, importing, loadImportHistory, notify ] );

	return {
		importing,
		importResult,
		importHistory,
		validateFile,
		confirmImport,
	};
}
