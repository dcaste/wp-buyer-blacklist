import apiFetch from '@wordpress/api-fetch';
import {
	createInterpolateElement,
	useCallback,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { EntryDialog } from '../components/EntryDialog';
import { FieldLabel } from '../components/FieldLabel';
import { useEntries } from '../hooks/useEntries';
import { useEntryDetails } from '../hooks/useEntryDetails';
import { useEntryFilters } from '../hooks/useEntryFilters';
import type { Address, AdminConfig, Entry, Notice, NotifyFn } from '../types';
import { displayValue, emptyAddress, matchTypeLabel } from '../types';

type ManageEntriesTabProps = {
	config: AdminConfig;
	message: Notice;
	dialogMessage: Notice;
	setDialogMessage: ( notice: Notice ) => void;
	notify: NotifyFn;
};

const DIALOG_ID = 'wp-buyer-blacklist-entry-dialog';

export function ManageEntriesTab( {
	config,
	message,
	dialogMessage,
	setDialogMessage,
	notify,
}: ManageEntriesTabProps ) {
	const [ matchType, setMatchType ] = useState( 'email' );
	const [ email, setEmail ] = useState( '' );
	const [ address, setAddress ] = useState< Address >( emptyAddress );
	const [ reason, setReason ] = useState( '' );
	// The dialog edits its own copy, so opening it never touches the add form.
	const [ editReason, setEditReason ] = useState( '' );
	const dialog = useRef< HTMLDialogElement >( null );
	const resetPageRef = useRef< () => void >( () => {} );

	const handleReload = useCallback( () => {
		resetPageRef.current();
	}, [] );

	const { entries, summary, load, refresh } = useEntries(
		notify,
		handleReload
	);
	const filters = useEntryFilters( entries, config.selectedIds );
	resetPageRef.current = filters.resetPage;

	const {
		selectedEntry,
		events,
		attempts,
		buyerContext,
		detailsStatus,
		detailsStatusText,
		inspect: inspectEntry,
		clearSelection,
		refreshDetails,
	} = useEntryDetails( notify );

	const inspect = ( entry: Entry ) => {
		setEditReason( entry.reason );
		setDialogMessage( null );
		inspectEntry( entry );
	};

	// Opens the dialog in browsers without Invoker Commands. Where the button's command already opened it, this does nothing.
	const openDialog = () => {
		if ( dialog.current && ! dialog.current.open ) {
			dialog.current.showModal?.();
		}
	};

	const submit = async ( event: React.FormEvent ) => {
		event.preventDefault();
		try {
			const path =
				matchType === 'email'
					? '/wp-buyer-blacklist/v1/email-entries'
					: '/wp-buyer-blacklist/v1/address-entries';
			const data =
				matchType === 'email'
					? { email, reason }
					: { match_type: matchType, ...address, reason };
			await apiFetch( { path, method: 'POST', data } );
			setEmail( '' );
			setAddress( emptyAddress );
			setReason( '' );
			notify( __( 'Blacklist entry created.', 'wp-buyer-blacklist' ) );
			void load();
		} catch ( error: unknown ) {
			notify( ( error as { message: string } ).message, { error: true } );
		}
	};

	const update = async ( data: Record< string, string | boolean > ) => {
		if ( ! selectedEntry ) {
			return;
		}
		try {
			await apiFetch( {
				path: `/wp-buyer-blacklist/v1/email-entries/${ selectedEntry.id }`,
				method: 'PATCH',
				data,
			} );
			notify( __( 'Blacklist entry updated.', 'wp-buyer-blacklist' ), {
				inDialog: true,
			} );
			const refreshedEntries = await refresh();
			const refreshedEntry = refreshedEntries.find(
				( entry ) => entry.id === selectedEntry.id
			);
			if ( refreshedEntry ) {
				setEditReason( refreshedEntry.reason );
				refreshDetails( refreshedEntry );
			}
		} catch ( error: unknown ) {
			notify( ( error as { message: string } ).message, {
				error: true,
				inDialog: true,
			} );
		}
	};

	const saveReason = ( event: React.FormEvent ) => {
		event.preventDefault();
		// The browser checks required before submitting; this also covers a reason of only spaces.
		if ( ! editReason.trim() ) {
			notify(
				__(
					'Enter a reason for this Blacklist entry.',
					'wp-buyer-blacklist'
				),
				{ error: true, inDialog: true }
			);
			return;
		}
		void update( { reason: editReason } );
	};

	const remove = async () => {
		if (
			! selectedEntry ||
			// eslint-disable-next-line no-alert -- Destructive delete requires explicit browser confirmation.
			! window.confirm(
				sprintf(
					/* translators: %s: the Blacklist entry value, such as an email address. */ __(
						'Delete %s? This cannot be undone.',
						'wp-buyer-blacklist'
					),
					displayValue( selectedEntry )
				)
			)
		) {
			return;
		}
		try {
			await apiFetch( {
				path: `/wp-buyer-blacklist/v1/email-entries/${ selectedEntry.id }`,
				method: 'DELETE',
				data: { confirm: true },
			} );
			dialog.current?.close();
			clearSelection();
			setDialogMessage( null );
			notify( __( 'Blacklist entry deleted.', 'wp-buyer-blacklist' ) );
			void load();
		} catch ( error: unknown ) {
			notify( ( error as { message: string } ).message, {
				error: true,
				inDialog: true,
			} );
		}
	};

	const addressField = (
		field: keyof Address,
		label: string,
		description: string,
		required = true
	) => (
		<p>
			<FieldLabel htmlFor={ `wp-buyer-blacklist-${ field }` }>
				{ label }
			</FieldLabel>
			<input
				aria-describedby={ `wp-buyer-blacklist-${ field }-description` }
				className="regular-text"
				id={ `wp-buyer-blacklist-${ field }` }
				required={ required }
				value={ address[ field ] }
				onChange={ ( event ) =>
					setAddress( { ...address, [ field ]: event.target.value } )
				}
			/>
			<small id={ `wp-buyer-blacklist-${ field }-description` }>
				{ description }
			</small>
		</p>
	);

	return (
		<main className="wpbb-page">
			<section
				className="wpbb-summary"
				aria-label={ __(
					'Blacklist entry summary',
					'wp-buyer-blacklist'
				) }
			>
				{ [
					[
						__( 'Total entries', 'wp-buyer-blacklist' ),
						summary.total_entries,
						__( 'All Blacklist entries.', 'wp-buyer-blacklist' ),
						'entries',
						'is-primary',
					],
					[
						__( 'Active entries', 'wp-buyer-blacklist' ),
						summary.active_entries,
						__(
							'Currently blocking matching Buyers.',
							'wp-buyer-blacklist'
						),
						'active',
						'is-success',
					],
					[
						__( 'Inactive entries', 'wp-buyer-blacklist' ),
						summary.inactive_entries,
						__(
							'Kept without blocking Buyers.',
							'wp-buyer-blacklist'
						),
						'inactive',
						'is-neutral',
					],
					[
						__( 'Blocked attempts', 'wp-buyer-blacklist' ),
						summary.blocked_attempts,
						__(
							'Checkout attempts prevented.',
							'wp-buyer-blacklist'
						),
						'blocked-attempts',
						'is-danger',
					],
				].map( ( [ label, total, description, icon, iconClass ] ) => (
					<article className="wpbb-card" key={ String( label ) }>
						<span
							className={ `wpbb-icon-tile ${ iconClass } is-${ icon }` }
							aria-hidden="true"
						/>
						<div>
							<p>{ label }</p>
							<strong>{ total }</strong>
							<small>{ description }</small>
						</div>
					</article>
				) ) }
			</section>
			<section className="wpbb-card">
				<form className="wpbb-entry-form" onSubmit={ submit }>
					<h2>
						{ __(
							'Add new Blacklist entry',
							'wp-buyer-blacklist'
						) }
					</h2>
					<p className="wpbb-entry-form-intro">
						{ __(
							'Add an email or structured address to block matching Buyers at checkout.',
							'wp-buyer-blacklist'
						) }
					</p>
					<p>
						<FieldLabel htmlFor="wp-buyer-blacklist-match-type">
							{ __( 'Match type', 'wp-buyer-blacklist' ) }
						</FieldLabel>
						<select
							aria-describedby="wp-buyer-blacklist-match-type-description"
							id="wp-buyer-blacklist-match-type"
							value={ matchType }
							onChange={ ( event ) =>
								setMatchType( event.target.value )
							}
						>
							<option value="email">
								{ __( 'Email', 'wp-buyer-blacklist' ) }
							</option>
							<option value="billing_address">
								{ __(
									'Billing address',
									'wp-buyer-blacklist'
								) }
							</option>
							<option value="shipping_address">
								{ __(
									'Shipping address',
									'wp-buyer-blacklist'
								) }
							</option>
						</select>
						<small id="wp-buyer-blacklist-match-type-description">
							{ createInterpolateElement(
								__(
									'Choose the Buyer detail to match during checkout. To block by Customer ID, enroll the Customer from the <a>Users screen</a>.',
									'wp-buyer-blacklist'
								),
								{
									// eslint-disable-next-line jsx-a11y/anchor-has-content -- Anchor text is supplied by createInterpolateElement.
									a: <a href={ config.usersUrl } />,
								}
							) }
						</small>
					</p>
					{ matchType === 'email' && (
						<p>
							<FieldLabel htmlFor="wp-buyer-blacklist-email">
								{ __( 'Email', 'wp-buyer-blacklist' ) }
							</FieldLabel>
							<input
								aria-describedby="wp-buyer-blacklist-email-description"
								className="regular-text"
								id="wp-buyer-blacklist-email"
								placeholder={ __(
									'e.g. customer@example.com',
									'wp-buyer-blacklist'
								) }
								type="email"
								required
								value={ email }
								onChange={ ( event ) =>
									setEmail( event.target.value )
								}
							/>
							<small id="wp-buyer-blacklist-email-description">
								{ __(
									'Enter the full email address to block.',
									'wp-buyer-blacklist'
								) }
							</small>
						</p>
					) }
					{ matchType.includes( 'address' ) && (
						<>
							{ addressField(
								'address_line_1',
								__( 'Address line 1', 'wp-buyer-blacklist' ),
								__(
									'Enter the building number and street name.',
									'wp-buyer-blacklist'
								)
							) }
							{ addressField(
								'address_line_2',
								__( 'Address line 2', 'wp-buyer-blacklist' ),
								__(
									'Add an apartment, suite, or unit when needed.',
									'wp-buyer-blacklist'
								),
								false
							) }
							{ addressField(
								'city',
								__( 'City', 'wp-buyer-blacklist' ),
								__(
									'Enter the city or town.',
									'wp-buyer-blacklist'
								)
							) }
							{ addressField(
								'state',
								__( 'State', 'wp-buyer-blacklist' ),
								__(
									'Enter the state, province, or region. Leave empty if the country has none.',
									'wp-buyer-blacklist'
								),
								false
							) }
							{ addressField(
								'postcode',
								__( 'Postcode', 'wp-buyer-blacklist' ),
								__(
									'Enter the postal or ZIP code.',
									'wp-buyer-blacklist'
								)
							) }
							{ addressField(
								'country',
								__( 'Country', 'wp-buyer-blacklist' ),
								__(
									'Enter the two-letter country code, such as US.',
									'wp-buyer-blacklist'
								)
							) }
						</>
					) }
					<p className="wpbb-entry-reason">
						<FieldLabel htmlFor="wp-buyer-blacklist-reason">
							{ __( 'Reason', 'wp-buyer-blacklist' ) }
						</FieldLabel>
						<textarea
							aria-describedby="wp-buyer-blacklist-reason-description"
							className="large-text"
							id="wp-buyer-blacklist-reason"
							required
							placeholder={ __(
								'Add a reason for this Blacklist entry…',
								'wp-buyer-blacklist'
							) }
							value={ reason }
							onChange={ ( event ) =>
								setReason( event.target.value )
							}
						/>
						<small id="wp-buyer-blacklist-reason-description">
							{ __(
								'This helps operators understand why the Buyer was blacklisted.',
								'wp-buyer-blacklist'
							) }
						</small>
					</p>
					<button className="button button-primary" type="submit">
						{ __( 'Add entry', 'wp-buyer-blacklist' ) }
					</button>
				</form>
			</section>
			{ message && <p className="wpbb-notice">{ message.text }</p> }
			<section className="wpbb-card wpbb-entries-card">
				<h2>{ __( 'Blacklist entries', 'wp-buyer-blacklist' ) }</h2>
				<div className="wpbb-filters">
					<p>
						<FieldLabel htmlFor="wp-buyer-blacklist-search">
							{ __( 'Search entries', 'wp-buyer-blacklist' ) }
						</FieldLabel>
						<input
							id="wp-buyer-blacklist-search"
							type="search"
							value={ filters.query }
							onChange={ ( event ) =>
								filters.updateQuery( event.target.value )
							}
						/>
					</p>
					<p>
						<FieldLabel htmlFor="wp-buyer-blacklist-type-filter">
							{ __( 'Match type', 'wp-buyer-blacklist' ) }
						</FieldLabel>
						<select
							id="wp-buyer-blacklist-type-filter"
							value={ filters.typeFilter }
							onChange={ ( event ) =>
								filters.updateTypeFilter( event.target.value )
							}
						>
							<option value="">
								{ __(
									'All Match types',
									'wp-buyer-blacklist'
								) }
							</option>
							<option value="email">
								{ __( 'Email', 'wp-buyer-blacklist' ) }
							</option>
							<option value="customer_id">
								{ __( 'Customer ID', 'wp-buyer-blacklist' ) }
							</option>
							<option value="billing_address">
								{ __(
									'Billing address',
									'wp-buyer-blacklist'
								) }
							</option>
							<option value="shipping_address">
								{ __(
									'Shipping address',
									'wp-buyer-blacklist'
								) }
							</option>
						</select>
					</p>
					<p>
						<FieldLabel htmlFor="wp-buyer-blacklist-status-filter">
							{ __( 'Status', 'wp-buyer-blacklist' ) }
						</FieldLabel>
						<select
							id="wp-buyer-blacklist-status-filter"
							value={ filters.statusFilter }
							onChange={ ( event ) =>
								filters.updateStatusFilter( event.target.value )
							}
						>
							<option value="">
								{ __( 'All statuses', 'wp-buyer-blacklist' ) }
							</option>
							<option value="active">
								{ __( 'Active', 'wp-buyer-blacklist' ) }
							</option>
							<option value="inactive">
								{ __( 'Inactive', 'wp-buyer-blacklist' ) }
							</option>
						</select>
					</p>
					<button
						className="button"
						type="button"
						onClick={ filters.reset }
					>
						{ __( 'Reset', 'wp-buyer-blacklist' ) }
					</button>
				</div>
				<div className="wpbb-table-wrap">
					<table className="widefat striped">
						<thead>
							<tr>
								<th>
									{ __( 'Match type', 'wp-buyer-blacklist' ) }
								</th>
								<th>
									{ __(
										'Canonical value',
										'wp-buyer-blacklist'
									) }
								</th>
								<th>
									{ __( 'Reason', 'wp-buyer-blacklist' ) }
								</th>
								<th>
									{ __( 'Status', 'wp-buyer-blacklist' ) }
								</th>
								<th>
									<button
										className="button-link"
										onClick={ filters.toggleSort }
									>
										{ __(
											'Updated',
											'wp-buyer-blacklist'
										) }
									</button>
								</th>
								<th>
									{ __( 'Actions', 'wp-buyer-blacklist' ) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ filters.pageEntries.map( ( entry ) => (
								<tr key={ entry.id }>
									<td>
										{ matchTypeLabel(
											entry.match_type ?? 'email'
										) }
									</td>
									<td>{ displayValue( entry ) }</td>
									<td>{ entry.reason }</td>
									<td>
										<span
											className={ `wp-buyer-blacklist-status-badge ${
												entry.is_active === '1'
													? 'is-active'
													: 'is-inactive'
											}` }
										>
											{ entry.is_active === '1'
												? __(
														'Active',
														'wp-buyer-blacklist'
												  )
												: __(
														'Inactive',
														'wp-buyer-blacklist'
												  ) }
										</span>
									</td>
									<td>{ entry.created_at }</td>
									<td>
										<button
											className="button"
											// eslint-disable-next-line react/no-unknown-property -- HTML Invoker Commands attribute.
											commandfor={ DIALOG_ID }
											// eslint-disable-next-line react/no-unknown-property -- HTML Invoker Commands attribute.
											command="show-modal"
											onClick={ () => {
												inspect( entry );
												openDialog();
											} }
										>
											{ __(
												'Manage',
												'wp-buyer-blacklist'
											) }
										</button>
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
				</div>
				<div className="tablenav">
					<div className="tablenav-pages" style={ { float: 'left' } }>
						<button
							className="button"
							disabled={ filters.currentPage === 1 }
							onClick={ () =>
								filters.setPage( filters.currentPage - 1 )
							}
						>
							{ __( 'Previous', 'wp-buyer-blacklist' ) }
						</button>{ ' ' }
						<span>
							{ sprintf(
								/* translators: 1: current page number, 2: total number of pages. */ __(
									'%1$d of %2$d',
									'wp-buyer-blacklist'
								),
								filters.currentPage,
								filters.pages
							) }
						</span>{ ' ' }
						<button
							className="button"
							disabled={ filters.currentPage === filters.pages }
							onClick={ () =>
								filters.setPage( filters.currentPage + 1 )
							}
						>
							{ __( 'Next', 'wp-buyer-blacklist' ) }
						</button>
					</div>
				</div>
			</section>
			<EntryDialog
				dialogRef={ dialog }
				dialogId={ DIALOG_ID }
				selectedEntry={ selectedEntry }
				editReason={ editReason }
				setEditReason={ setEditReason }
				dialogMessage={ dialogMessage }
				detailsStatus={ detailsStatus }
				detailsStatusText={ detailsStatusText }
				buyerContext={ buyerContext }
				events={ events }
				attempts={ attempts }
				canManagePrivacyData={ config.canManagePrivacyData }
				dossierExportUrl={ config.dossierExportUrl }
				onClose={ () => {
					clearSelection();
					setDialogMessage( null );
				} }
				onSaveReason={ saveReason }
				onToggleActive={ () => {
					if ( selectedEntry ) {
						void update( {
							is_active: selectedEntry.is_active !== '1',
						} );
					}
				} }
				onDelete={ remove }
			/>
		</main>
	);
}
