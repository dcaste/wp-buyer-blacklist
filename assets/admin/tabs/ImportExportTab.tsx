import { __, _n, sprintf } from '@wordpress/i18n';
import { FieldLabel } from '../components/FieldLabel';
import { useImportExport } from '../hooks/useImportExport';
import type { AdminConfig, Notice, NotifyFn } from '../types';

type ImportExportTabProps = {
	config: AdminConfig;
	message: Notice;
	notify: NotifyFn;
};

function outcomeLabel( outcome: string ): string {
	if ( outcome === 'completed' ) {
		return __( 'Completed', 'wp-buyer-blacklist' );
	}
	if ( outcome === 'warning' ) {
		return __( 'Completed with warnings', 'wp-buyer-blacklist' );
	}
	return __( 'Failed', 'wp-buyer-blacklist' );
}

export function ImportExportTab( {
	config,
	message,
	notify,
}: ImportExportTabProps ) {
	const {
		importing,
		importResult,
		importHistory,
		validateFile,
		confirmImport,
	} = useImportExport( notify );

	const validateImport = ( event: React.ChangeEvent< HTMLInputElement > ) =>
		validateFile( event.target.files?.[ 0 ] );

	return (
		<main className="wpbb-page wpbb-import-page">
			<div className="wpbb-import-cards">
				{ config.canManagePrivacyData && (
					<section className="wpbb-card wpbb-export-card">
						<span
							className="wpbb-icon-tile is-primary is-upload"
							aria-hidden="true"
						/>
						<div>
							<h2>
								{ __(
									'Export Blacklist entries',
									'wp-buyer-blacklist'
								) }
							</h2>
							<p>
								{ __(
									'Download all Blacklist entries to a CSV file. You can use this file to keep a backup or import it to another store.',
									'wp-buyer-blacklist'
								) }
							</p>
							<a
								className="button button-primary"
								href={ config.exportUrl }
							>
								<span
									className="wpbb-button-icon is-upload is-download"
									aria-hidden="true"
								/>
								{ __( 'Export CSV', 'wp-buyer-blacklist' ) }
							</a>
							<p className="description">
								{ __(
									'The exported file includes all Blacklist entries, including Match type, value, reason, status, and date added.',
									'wp-buyer-blacklist'
								) }
							</p>
						</div>
					</section>
				) }
				<section className="wpbb-card wpbb-import-card">
					<span
						className="wpbb-icon-tile is-primary is-upload"
						aria-hidden="true"
					/>
					<div>
						<h2>
							{ __(
								'Import Blacklist entries',
								'wp-buyer-blacklist'
							) }
						</h2>
						<p>
							{ __(
								'Upload a CSV file to add multiple Blacklist entries at once. Existing entries are not removed.',
								'wp-buyer-blacklist'
							) }
						</p>
					</div>
					<div
						className="wpbb-drop-target"
						onDragOver={ ( event ) => event.preventDefault() }
						onDrop={ ( event ) => {
							event.preventDefault();
							void validateFile( event.dataTransfer.files[ 0 ] );
						} }
					>
						<span
							className="wpbb-icon-tile is-primary is-upload"
							aria-hidden="true"
						/>
						<p>
							{ __(
								'Drag and drop your CSV file here',
								'wp-buyer-blacklist'
							) }
						</p>
						<span>{ __( 'or', 'wp-buyer-blacklist' ) }</span>
						<div className="wpbb-file-picker">
							<FieldLabel
								className="button"
								htmlFor="wp-buyer-blacklist-csv-file"
							>
								<span
									className="wpbb-button-icon is-upload"
									aria-hidden="true"
								/>
								{ __( 'Choose file', 'wp-buyer-blacklist' ) }
							</FieldLabel>
							<input
								className="wpbb-file-input"
								id="wp-buyer-blacklist-csv-file"
								type="file"
								accept=".csv,text/csv"
								onChange={ validateImport }
							/>
						</div>
						<small>
							{ __(
								'Accepted file type: CSV (.csv) · Maximum file size: 5 MB',
								'wp-buyer-blacklist'
							) }
						</small>
					</div>
					<div className="wpbb-import-example">
						<span
							className="wpbb-import-example-icon"
							aria-hidden="true"
						>
							i
						</span>
						<div>
							<strong>
								{ __(
									'Need a template?',
									'wp-buyer-blacklist'
								) }
							</strong>
							<p>
								{ __(
									'Download our example CSV file to see the correct format.',
									'wp-buyer-blacklist'
								) }
							</p>
						</div>
						<a className="button" href={ config.exampleCsvUrl }>
							<span
								className="wpbb-button-icon is-upload is-download"
								aria-hidden="true"
							/>
							{ __(
								'Download example CSV',
								'wp-buyer-blacklist'
							) }
						</a>
					</div>
				</section>
			</div>
			{ importResult && (
				<section className="wpbb-card">
					<h2>{ __( 'Import review', 'wp-buyer-blacklist' ) }</h2>
					<p>
						{ sprintf(
							/* translators: 1: number of valid rows, 2: number of duplicate rows, 3: number of rejected rows. */ __(
								'%1$d valid, %2$d duplicate, %3$d rejected.',
								'wp-buyer-blacklist'
							),
							importResult.valid,
							importResult.duplicates.length,
							importResult.rejected.length
						) }
					</p>
					{ importResult.token && (
						<button
							className="button button-primary"
							disabled={ importing }
							onClick={ confirmImport }
						>
							{ __( 'Confirm import', 'wp-buyer-blacklist' ) }
						</button>
					) }
					<ul>
						{ [
							...importResult.duplicates,
							...importResult.rejected,
						].map( ( row ) => (
							<li key={ `${ row.row }-${ row.reason }` }>
								{ sprintf(
									/* translators: 1: CSV row number, 2: why the row was not imported. */ __(
										'Row %1$d: %2$s',
										'wp-buyer-blacklist'
									),
									row.row,
									row.reason
								) }
							</li>
						) ) }
					</ul>
					{ importResult.created !== null && (
						<p>
							{ sprintf(
								/* translators: %d: number of entries created by the import. */ _n(
									'Created %d entry.',
									'Created %d entries.',
									importResult.created,
									'wp-buyer-blacklist'
								),
								importResult.created
							) }
						</p>
					) }
				</section>
			) }
			<section className="wpbb-card wpbb-import-history">
				<h2>{ __( 'Recent imports', 'wp-buyer-blacklist' ) }</h2>
				<p className="description">
					{ __(
						'View the status of your recent import activities.',
						'wp-buyer-blacklist'
					) }
				</p>
				{ importHistory.length ? (
					<div className="wpbb-table-wrap">
						<table className="widefat striped">
							<thead>
								<tr>
									<th>
										{ __(
											'Date and time',
											'wp-buyer-blacklist'
										) }
									</th>
									<th>
										{ __(
											'File name',
											'wp-buyer-blacklist'
										) }
									</th>
									<th>
										{ __(
											'Entries found',
											'wp-buyer-blacklist'
										) }
									</th>
									<th>
										{ __(
											'Imported',
											'wp-buyer-blacklist'
										) }
									</th>
									<th>
										{ __(
											'Skipped',
											'wp-buyer-blacklist'
										) }
									</th>
									<th>
										{ __( 'Status', 'wp-buyer-blacklist' ) }
									</th>
								</tr>
							</thead>
							<tbody>
								{ importHistory.map( ( item ) => (
									<tr key={ item.id }>
										<td>{ item.created_at }</td>
										<td>{ item.file_name }</td>
										<td>{ item.entries_found }</td>
										<td>{ item.entries_created }</td>
										<td>{ item.duplicates }</td>
										<td>
											<span
												className={ `wpbb-import-status is-${ item.outcome }` }
											>
												{ outcomeLabel( item.outcome ) }
											</span>
										</td>
									</tr>
								) ) }
							</tbody>
						</table>
					</div>
				) : (
					<p>
						{ __(
							'No imports have been recorded.',
							'wp-buyer-blacklist'
						) }
					</p>
				) }
			</section>
			{ message && <p className="wpbb-notice">{ message.text }</p> }
		</main>
	);
}
