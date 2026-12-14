import type { RefObject } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { FieldLabel } from './FieldLabel';
import type {
	AuditEvent,
	BlockedAttempt,
	BuyerContext,
	DetailsStatus,
	Entry,
	Notice,
} from '../types';
import { displayValue, formatAddress, matchTypeLabel } from '../types';

type EntryDialogProps = {
	dialogRef: RefObject< HTMLDialogElement >;
	dialogId: string;
	selectedEntry: Entry | null;
	editReason: string;
	setEditReason: ( value: string ) => void;
	dialogMessage: Notice;
	detailsStatus: DetailsStatus;
	detailsStatusText: string;
	buyerContext: BuyerContext | null;
	events: AuditEvent[];
	attempts: BlockedAttempt[];
	canManagePrivacyData: boolean;
	dossierExportUrl: string;
	onClose: () => void;
	onSaveReason: ( event: React.FormEvent ) => void;
	onToggleActive: () => void;
	onDelete: () => void;
};

export function EntryDialog( {
	dialogRef,
	dialogId,
	selectedEntry,
	editReason,
	setEditReason,
	dialogMessage,
	detailsStatus,
	detailsStatusText,
	buyerContext,
	events,
	attempts,
	canManagePrivacyData,
	dossierExportUrl,
	onClose,
	onSaveReason,
	onToggleActive,
	onDelete,
}: EntryDialogProps ) {
	return (
		<dialog
			ref={ dialogRef }
			id={ dialogId }
			aria-labelledby="wpbb-entry-dialog-title"
			// eslint-disable-next-line react/no-unknown-property -- HTML dialog closedby attribute.
			closedby="closerequest"
			onClose={ onClose }
		>
			{ selectedEntry && (
				<section className="wpbb-entry-dialog">
					<header className="wpbb-entry-dialog-header">
						<div>
							<h2 id="wpbb-entry-dialog-title">
								{ __(
									'Manage Blacklist entry',
									'wp-buyer-blacklist'
								) }
							</h2>
							<p>
								{ __(
									'View and manage the details for this Blacklist entry.',
									'wp-buyer-blacklist'
								) }
							</p>
						</div>
						<button
							className="wpbb-entry-dialog-close"
							aria-label={ __(
								'Close dialog',
								'wp-buyer-blacklist'
							) }
							// eslint-disable-next-line react/no-unknown-property -- HTML Invoker Commands attribute.
							commandfor={ dialogId }
							// eslint-disable-next-line react/no-unknown-property -- HTML Invoker Commands attribute.
							command="close"
							onClick={ () => dialogRef.current?.close() }
						>
							<span
								className="wpbb-modal-icon is-close"
								aria-hidden="true"
							/>
						</button>
					</header>
					{ dialogMessage && (
						<p className="wpbb-notice wpbb-entry-dialog-notice">
							{ dialogMessage.text }
						</p>
					) }
					<div className="wpbb-entry-dialog-grid">
						<div className="wpbb-entry-dialog-main">
							<section className="wpbb-buyer-details">
								<h3>
									<span className="wpbb-buyer-avatar">
										<span
											className="wpbb-modal-icon is-user"
											aria-hidden="true"
										/>
									</span>
									{ __(
										'Buyer details',
										'wp-buyer-blacklist'
									) }
								</h3>
								<div className="wpbb-buyer-details-card">
									<div className="wpbb-buyer-entry">
										<span>
											{ matchTypeLabel(
												selectedEntry.match_type ??
													'email'
											) }
										</span>
										<strong>
											{ displayValue( selectedEntry ) }
										</strong>
									</div>
									{ detailsStatus !== 'ready' && (
										<p>{ detailsStatusText }</p>
									) }
									{ detailsStatus === 'ready' &&
										( buyerContext?.buyer ? (
											<>
												<div className="wpbb-buyer-identity">
													<strong>
														{
															buyerContext.buyer
																.name
														}{ ' ' }
														(#
														{
															buyerContext.buyer
																.id
														}
														)
													</strong>
													<span>
														{
															buyerContext.buyer
																.email
														}
													</span>
												</div>
												<div className="wpbb-buyer-addresses">
													<div>
														<span
															className="wpbb-modal-icon is-pin"
															aria-hidden="true"
														/>
														<p>
															<strong>
																{ __(
																	'Billing address',
																	'wp-buyer-blacklist'
																) }
															</strong>
															<br />
															{ formatAddress(
																buyerContext
																	.buyer
																	.billing_address
															) ||
																__(
																	'Not provided',
																	'wp-buyer-blacklist'
																) }
														</p>
													</div>
													<div>
														<span
															className="wpbb-modal-icon is-pin"
															aria-hidden="true"
														/>
														<p>
															<strong>
																{ __(
																	'Shipping address',
																	'wp-buyer-blacklist'
																) }
															</strong>
															<br />
															{ formatAddress(
																buyerContext
																	.buyer
																	.shipping_address
															) ||
																__(
																	'Not provided',
																	'wp-buyer-blacklist'
																) }
														</p>
													</div>
												</div>
											</>
										) : (
											<p>
												{ buyerContext?.message ??
													__(
														'No uniquely identified registered Buyer.',
														'wp-buyer-blacklist'
													) }
											</p>
										) ) }
								</div>
							</section>
							<form
								className="wpbb-entry-reason-editor"
								id="wpbb-entry-reason-form"
								onSubmit={ onSaveReason }
							>
								<h3>
									{ __( 'Reason', 'wp-buyer-blacklist' ) }
								</h3>
								<p>
									{ __(
										'Add a note to help you remember why this Buyer was blacklisted.',
										'wp-buyer-blacklist'
									) }
								</p>
								<FieldLabel htmlFor="wp-buyer-blacklist-edit-reason">
									{ __( 'Reason', 'wp-buyer-blacklist' ) }
								</FieldLabel>
								<textarea
									className="large-text"
									id="wp-buyer-blacklist-edit-reason"
									required
									maxLength={ 500 }
									value={ editReason }
									onChange={ ( event ) =>
										setEditReason( event.target.value )
									}
								/>
								<small>{ editReason.length } / 500</small>
							</form>
							<section className="wpbb-entry-status-editor">
								<h3>
									{ __( 'Status', 'wp-buyer-blacklist' ) }
								</h3>
								<p>
									{ __(
										'Control whether this entry is actively blocking Buyers from placing orders.',
										'wp-buyer-blacklist'
									) }
								</p>
								<button
									className="wpbb-entry-active-toggle"
									role="switch"
									aria-label={ __(
										'Active Blacklist entry',
										'wp-buyer-blacklist'
									) }
									aria-checked={
										selectedEntry.is_active === '1'
									}
									onClick={ onToggleActive }
								>
									<span aria-hidden="true" />
									{ selectedEntry.is_active === '1'
										? __( 'Active', 'wp-buyer-blacklist' )
										: __(
												'Inactive',
												'wp-buyer-blacklist'
										  ) }
								</button>
								<small>
									{ selectedEntry.is_active === '1'
										? __(
												'This entry is currently blocking matching Buyers.',
												'wp-buyer-blacklist'
										  )
										: __(
												'This entry is not blocking matching Buyers.',
												'wp-buyer-blacklist'
										  ) }
								</small>
							</section>
							<footer className="wpbb-entry-dialog-footer">
								{ canManagePrivacyData && (
									<>
										<div>
											<button
												className="button wp-buyer-blacklist-delete-entry"
												onClick={ onDelete }
											>
												<span
													className="wpbb-button-icon is-trash"
													aria-hidden="true"
												/>
												{ __(
													'Delete entry',
													'wp-buyer-blacklist'
												) }
											</button>
											<p>
												{ __(
													'Permanently remove this entry from the Blacklist.',
													'wp-buyer-blacklist'
												) }
											</p>
										</div>
										<a
											className="button"
											href={ `${ dossierExportUrl }&entry_id=${ selectedEntry.id }` }
										>
											<span
												className="wpbb-button-icon is-download"
												aria-hidden="true"
											/>
											{ __(
												'Export dossier',
												'wp-buyer-blacklist'
											) }
										</a>
									</>
								) }
								<button
									className="button button-primary"
									type="submit"
									form="wpbb-entry-reason-form"
								>
									{ __(
										'Save changes',
										'wp-buyer-blacklist'
									) }
								</button>
							</footer>
						</div>
						<aside className="wpbb-entry-dialog-details">
							<section className="wpbb-entry-dialog-panel wpbb-audit-history">
								<h3>
									<span
										className="wpbb-icon-tile is-primary is-audit-history"
										aria-hidden="true"
									/>
									{ __(
										'Audit history',
										'wp-buyer-blacklist'
									) }
								</h3>
								{ detailsStatus !== 'ready' && (
									<p>{ detailsStatusText }</p>
								) }
								{ detailsStatus === 'ready' &&
									( events.length ? (
										<ul>
											{ events.map( ( event ) => (
												<li
													key={ `${ event.created_at }-${ event.action }` }
												>
													<strong>
														{ event.action }
													</strong>{ ' ' }
													<span>
														{ sprintf(
															/* translators: %s: display name of the user who made the change. */ __(
																'by %s',
																'wp-buyer-blacklist'
															),
															event.actor_name ??
																__(
																	'System',
																	'wp-buyer-blacklist'
																)
														) }
													</span>
													<time>
														{ event.created_at }
													</time>
												</li>
											) ) }
										</ul>
									) : (
										<p>
											{ __(
												'No Audit events yet.',
												'wp-buyer-blacklist'
											) }
										</p>
									) ) }
							</section>
							<section className="wpbb-entry-dialog-panel wpbb-blocked-attempts">
								<h3>
									<span
										className="wpbb-icon-tile is-danger is-blocked-attempts"
										aria-hidden="true"
									/>
									{ __(
										'Blocked attempts',
										'wp-buyer-blacklist'
									) }{ ' ' }
									<span className="wpbb-attempt-count">
										{ attempts.length }
									</span>
								</h3>
								{ detailsStatus !== 'ready' && (
									<p>{ detailsStatusText }</p>
								) }
								{ detailsStatus === 'ready' &&
									( attempts.length ? (
										<ol>
											{ attempts.map( ( attempt ) => (
												<li key={ attempt.id }>
													<time>
														{ attempt.created_at }
													</time>
												</li>
											) ) }
										</ol>
									) : (
										<div className="wpbb-no-attempts">
											<span
												className="wpbb-modal-icon is-locked"
												aria-hidden="true"
											/>
											<strong>
												{ __(
													'No blocked attempts yet',
													'wp-buyer-blacklist'
												) }
											</strong>
											<p>
												{ __(
													'This Buyer has not triggered any blocked order attempts.',
													'wp-buyer-blacklist'
												) }
											</p>
										</div>
									) ) }
								<p className="wpbb-attempts-note">
									<span
										className="wpbb-import-example-icon"
										aria-hidden="true"
									>
										i
									</span>
									{ __(
										'When this Buyer attempts to place an order, the attempt appears here.',
										'wp-buyer-blacklist'
									) }
								</p>
							</section>
						</aside>
					</div>
				</section>
			) }
		</dialog>
	);
}
