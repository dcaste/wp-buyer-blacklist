/**
 * Opens the Users-list dialogs for enrolling a Buyer and managing matching entries.
 *
 * The dialogs are printed on admin_footer-users.php, after footer scripts, so
 * this waits for the whole page to be parsed.
 */

import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import type { BuyerContext, Entry } from './types';

type MatchTypeAvailability = {
	email: boolean;
	customer_id: boolean;
	billing_address: boolean;
	shipping_address: boolean;
};

type BuyerModalData = {
	id?: number | string;
	name?: string;
	email?: string;
	billing_address?: string;
	shipping_address?: string;
	match_types?: Partial< MatchTypeAvailability >;
};

type CustomerEntry = Pick<
	Entry,
	'id' | 'match_type' | 'value' | 'reason' | 'is_active'
>;

type MatchTypeKey = keyof MatchTypeAvailability;

document.addEventListener( 'DOMContentLoaded', () => {
	const dialog = document.getElementById(
		'wp-buyer-blacklist-enroll-customer-dialog'
	) as HTMLDialogElement | null;
	if ( ! dialog ) {
		return;
	}
	const manageDialog = document.getElementById(
		'wp-buyer-blacklist-manage-customer-dialog'
	) as HTMLDialogElement | null;

	// Reads JSON from a data attribute, falling back when it is missing or malformed.
	const parseData = < T >( value: string | undefined, fallback: T ): T => {
		try {
			return ( JSON.parse( value || '' ) as T | null ) ?? fallback;
		} catch {
			return fallback;
		}
	};

	document
		.querySelectorAll< HTMLButtonElement >(
			'.wp-buyer-blacklist-enroll-customer'
		)
		.forEach( ( button ) =>
			button.addEventListener( 'click', () => {
				const buyer = parseData< BuyerModalData >(
					button.dataset.buyer,
					{}
				);
				if ( ! buyer.id || ! buyer.match_types ) {
					return;
				}
				const customerIdInput =
					dialog.querySelector< HTMLInputElement >(
						'[name="customer_id"]'
					);
				if ( customerIdInput ) {
					customerIdInput.value = String( buyer.id );
				}
				const buyerFields: Record<
					string,
					string | number | undefined
				> = {
					name: buyer.name,
					id: buyer.id,
					email: buyer.email,
					billing_address: buyer.billing_address,
					shipping_address: buyer.shipping_address,
				};
				Object.entries( buyerFields ).forEach( ( [ field, value ] ) => {
					const target = dialog.querySelector(
						`[data-buyer-field="${ field }"]`
					);
					if ( target ) {
						target.textContent = String( value ?? '' );
					}
				} );
				const matchType = dialog.querySelector< HTMLSelectElement >(
					'[name="match_type"]'
				);
				if ( ! matchType ) {
					return;
				}
				matchType.replaceChildren();
				const matchTypeLabels: [ MatchTypeKey, string ][] = [
					[ 'email', __( 'Email', 'wp-buyer-blacklist' ) ],
					[
						'customer_id',
						__( 'Customer ID', 'wp-buyer-blacklist' ),
					],
					[
						'billing_address',
						__( 'Billing address', 'wp-buyer-blacklist' ),
					],
					[
						'shipping_address',
						__( 'Shipping address', 'wp-buyer-blacklist' ),
					],
				];
				const availability = buyer.match_types;
				matchTypeLabels.forEach( ( [ value, label ] ) => {
					const available = Boolean( availability[ value ] );
					const option = new window.Option(
						available
							? label
							: sprintf(
									/* translators: %s: Match type name. */
									__(
										'%s (unavailable)',
										'wp-buyer-blacklist'
									),
									label
							  ),
						value,
						false,
						value === 'email' && available
					);
					option.disabled = ! available;
					matchType.add( option );
				} );
				// A disabled option can still be the selected one, so check the option, not the value.
				if ( matchType.options[ matchType.selectedIndex ]?.disabled ) {
					matchType.selectedIndex = Array.from(
						matchType.options
					).findIndex( ( option ) => ! option.disabled );
				}
				dialog.showModal();
			} )
		);

	dialog
		.querySelector( '[data-close-dialog]' )
		?.addEventListener( 'click', () => dialog.close() );

	if ( ! manageDialog ) {
		return;
	}

	let entries: CustomerEntry[] = [];
	let manageButton: HTMLButtonElement | null = null;
	// Counts Buyer context requests so that only the latest one is shown.
	let contextRequest = 0;
	const selector =
		manageDialog.querySelector< HTMLSelectElement >( 'select' );
	const reason =
		manageDialog.querySelector< HTMLTextAreaElement >( 'textarea' );
	const result = manageDialog.querySelector< HTMLElement >(
		'[data-manage-result]'
	);
	const context = manageDialog.querySelector< HTMLElement >(
		'[data-buyer-context]'
	);
	const saveButton =
		manageDialog.querySelector< HTMLButtonElement >( '[data-save-entry]' );
	const toggleButton = manageDialog.querySelector< HTMLButtonElement >(
		'[data-toggle-entry]'
	);
	if (
		! selector ||
		! reason ||
		! result ||
		! context ||
		! saveButton ||
		! toggleButton
	) {
		return;
	}

	const showResult = (
		message: string,
		status: '' | 'success' | 'error' = ''
	) => {
		result.textContent = message;
		result.classList.toggle( 'is-success', status === 'success' );
		result.classList.toggle( 'is-error', status === 'error' );
	};

	// Sends one change at a time, so clicks cannot race each other.
	const send = async (
		entry: CustomerEntry | undefined,
		data: Record< string, string | boolean >,
		apply: () => void
	) => {
		if ( ! entry || saveButton.disabled ) {
			return;
		}
		saveButton.disabled = true;
		toggleButton.disabled = true;
		try {
			await apiFetch( {
				path: `/wp-buyer-blacklist/v1/email-entries/${ entry.id }`,
				method: 'PATCH',
				data,
			} );
			apply();
			showResult(
				__( 'Blacklist entry updated.', 'wp-buyer-blacklist' ),
				'success'
			);
		} catch ( error: unknown ) {
			showResult( ( error as { message: string } ).message, 'error' );
		} finally {
			saveButton.disabled = false;
			toggleButton.disabled = false;
		}
	};

	const selected = (): CustomerEntry | undefined =>
		entries.find( ( entry ) => String( entry.id ) === selector.value );

	const renderOptions = () => {
		const value = selector.value;
		selector.replaceChildren(
			...entries.map(
				( entry ) =>
					new window.Option(
						sprintf(
							/* translators: 1: Match type, 2: entry value, 3: entry status. */
							__( '%1$s: %2$s (%3$s)', 'wp-buyer-blacklist' ),
							entry.match_type,
							entry.value,
							entry.is_active === '1'
								? __( 'Active', 'wp-buyer-blacklist' )
								: __( 'Inactive', 'wp-buyer-blacklist' )
						),
						entry.id
					)
			)
		);
		if ( value ) {
			selector.value = value;
		}
	};

	// Keeps the Users-list row in step with changes made in the dialog.
	const renderRow = () => {
		if ( ! manageButton ) {
			return;
		}
		manageButton.dataset.entries = JSON.stringify( entries );
		const badge = manageButton.parentElement?.querySelector(
			'.wp-buyer-blacklist-status-badge'
		);
		if ( ! badge ) {
			return;
		}
		const active = entries.some( ( entry ) => entry.is_active === '1' );
		badge.classList.toggle( 'is-active', active );
		badge.classList.toggle( 'is-inactive', ! active );
		badge.textContent = active
			? __( 'Blacklisted', 'wp-buyer-blacklist' )
			: __( 'Inactive', 'wp-buyer-blacklist' );
		if ( active ) {
			badge.setAttribute( 'tabindex', '0' );
			badge.setAttribute(
				'aria-label',
				__(
					'Blacklisted. This Buyer cannot place new orders.',
					'wp-buyer-blacklist'
				)
			);
			badge.setAttribute(
				'data-wpbb-tooltip',
				__(
					'This Buyer is blacklisted from placing new orders in your store.',
					'wp-buyer-blacklist'
				)
			);
		} else {
			badge.removeAttribute( 'tabindex' );
			badge.removeAttribute( 'aria-label' );
			badge.removeAttribute( 'data-wpbb-tooltip' );
		}
	};

	const renderEntry = async () => {
		const entry = selected();
		const request = ++contextRequest;
		if ( ! entry ) {
			context.textContent = '';
			return;
		}
		reason.value = entry.reason;
		toggleButton.textContent =
			entry.is_active === '1'
				? __( 'Deactivate', 'wp-buyer-blacklist' )
				: __( 'Activate', 'wp-buyer-blacklist' );
		showResult( '' );
		context.textContent = __( 'Loading…', 'wp-buyer-blacklist' );
		let text = '';
		try {
			const response = await apiFetch< BuyerContext >( {
				path: `/wp-buyer-blacklist/v1/email-entries/${ entry.id }/buyer-context`,
			} );
			text = response.buyer
				? sprintf(
						/* translators: 1: Buyer name, 2: Buyer ID. */
						__(
							'Current Buyer: %1$s (#%2$d)',
							'wp-buyer-blacklist'
						),
						response.buyer.name,
						response.buyer.id
				  )
				: response.message ?? '';
		} catch {
			text = '';
		}
		// Another entry was selected while this one loaded.
		if ( request === contextRequest ) {
			context.textContent = text;
		}
	};

	document
		.querySelectorAll< HTMLButtonElement >(
			'.wp-buyer-blacklist-manage-customer'
		)
		.forEach( ( button ) =>
			button.addEventListener( 'click', () => {
				manageButton = button;
				const loaded = parseData< unknown >(
					button.dataset.entries,
					[]
				);
				entries = Array.isArray( loaded )
					? ( loaded as CustomerEntry[] )
					: [];
				selector.value = '';
				renderOptions();
				void renderEntry();
				manageDialog.showModal();
			} )
		);

	selector.addEventListener( 'change', () => {
		void renderEntry();
	} );
	saveButton.addEventListener( 'click', () => {
		const entry = selected();
		const value = reason.value;
		void send( entry, { reason: value }, () => {
			if ( entry ) {
				entry.reason = value;
			}
			renderRow();
		} );
	} );
	toggleButton.addEventListener( 'click', () => {
		const entry = selected();
		const active = entry?.is_active !== '1';
		void send( entry, { is_active: active }, () => {
			if ( entry ) {
				entry.is_active = active ? '1' : '0';
			}
			renderOptions();
			renderRow();
			void renderEntry();
		} );
	} );
} );
