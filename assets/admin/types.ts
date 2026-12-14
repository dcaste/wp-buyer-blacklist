import { __ } from '@wordpress/i18n';

export type Entry = {
	id: string;
	match_type: string;
	value: string;
	reason: string;
	is_active: string;
	created_at: string;
};

export type AuditEvent = {
	action: string;
	actor_id: string | null;
	actor_name: string | null;
	created_at: string;
};

export type BlockedAttempt = {
	id: string;
	identity_value: string;
	outcome: string;
	created_at: string;
};

export type Address = {
	address_line_1: string;
	address_line_2: string;
	city: string;
	state: string;
	postcode: string;
	country: string;
};

export type ImportResult = {
	token: string;
	valid: number;
	created: number | null;
	duplicates: { row: number; reason: string }[];
	rejected: { row: number; reason: string }[];
};

export type BuyerContext = {
	buyer: {
		id: number;
		name: string;
		email: string;
		billing_address: Address;
		shipping_address: Address;
	} | null;
	message?: string;
};

export type Notice = { text: string; error: boolean } | null;

export type Summary = {
	total_entries: number;
	active_entries: number;
	inactive_entries: number;
	blocked_attempts: number;
};

export type ImportHistory = {
	id: string;
	file_name: string;
	entries_found: string;
	entries_created: string;
	duplicates: string;
	rejected: string;
	outcome: string;
	created_at: string;
};

export type DetailsStatus = 'loading' | 'failed' | 'ready';

export type NotifyOptions = {
	error?: boolean;
	inDialog?: boolean;
};

export type NotifyFn = ( text: string, options?: NotifyOptions ) => void;

export type AdminConfig = {
	tab: string;
	exportUrl: string;
	dossierExportUrl: string;
	exampleCsvUrl: string;
	usersUrl: string;
	canManagePrivacyData: boolean;
	selectedIds: number[];
};

export const emptyAddress: Address = {
	address_line_1: '',
	address_line_2: '',
	city: '',
	state: '',
	postcode: '',
	country: '',
};

export const emptySummary: Summary = {
	total_entries: 0,
	active_entries: 0,
	inactive_entries: 0,
	blocked_attempts: 0,
};

export const matchTypeLabel = ( matchType: string ): string =>
	( {
		email: __( 'Email', 'wp-buyer-blacklist' ),
		customer_id: __( 'Customer ID', 'wp-buyer-blacklist' ),
		billing_address: __( 'Billing address', 'wp-buyer-blacklist' ),
		shipping_address: __( 'Shipping address', 'wp-buyer-blacklist' ),
	} )[ matchType ] ?? matchType;

export const formatAddress = ( address: Address ): string =>
	[
		address.address_line_1,
		address.address_line_2,
		address.city,
		address.state,
		address.postcode,
		address.country,
	]
		.filter( Boolean )
		.join( ', ' );

export const displayValue = ( entry: Entry ): string => {
	if ( ! ( entry.match_type ?? 'email' ).includes( 'address' ) ) {
		return entry.value;
	}
	try {
		return formatAddress( JSON.parse( entry.value ) as Address );
	} catch {
		return entry.value;
	}
};

export const readAdminConfig = (): AdminConfig => {
	const root = document.getElementById( 'wp-buyer-blacklist-admin' );
	return {
		tab: root?.dataset.tab ?? 'manage',
		exportUrl: root?.dataset.exportUrl ?? '',
		dossierExportUrl: root?.dataset.dossierExportUrl ?? '',
		exampleCsvUrl: root?.dataset.exampleCsvUrl ?? '',
		usersUrl: root?.dataset.usersUrl ?? '',
		canManagePrivacyData: root?.dataset.canManagePrivacyData === '1',
		selectedIds: new URLSearchParams( window.location.search )
			.getAll( 'entry_ids[]' )
			.map( Number ),
	};
};
