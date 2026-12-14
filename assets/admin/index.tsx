import { speak } from '@wordpress/a11y';
import { createRoot, useCallback, useState } from '@wordpress/element';
import './style.scss';
import { ImportExportTab } from './tabs/ImportExportTab';
import { ManageEntriesTab } from './tabs/ManageEntriesTab';
import { SettingsTab } from './tabs/SettingsTab';
import type { Notice, NotifyOptions } from './types';
import { readAdminConfig } from './types';

export function App() {
	const [ message, setMessage ] = useState< Notice >( null );
	const [ dialogMessage, setDialogMessage ] = useState< Notice >( null );
	const config = readAdminConfig();

	// Shows a message and announces it. The page behind the modal dialog is inert, so messages from dialog actions show inside it.
	const notify = useCallback(
		(
			text: string,
			{ error = false, inDialog = false }: NotifyOptions = {}
		) => {
			( inDialog ? setDialogMessage : setMessage )( { text, error } );
			speak( text, error ? 'assertive' : 'polite' );
		},
		[]
	);

	if ( config.tab === 'import-export' ) {
		return (
			<ImportExportTab
				config={ config }
				message={ message }
				notify={ notify }
			/>
		);
	}

	if ( config.tab === 'settings' ) {
		return <SettingsTab />;
	}

	return (
		<ManageEntriesTab
			config={ config }
			message={ message }
			dialogMessage={ dialogMessage }
			setDialogMessage={ setDialogMessage }
			notify={ notify }
		/>
	);
}

const root = document.getElementById( 'wp-buyer-blacklist-admin' );
if ( root ) {
	createRoot( root ).render( <App /> );
}
