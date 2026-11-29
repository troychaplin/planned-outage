/**
 * WordPress dependencies
 */
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	ExternalLink,
	Flex,
	Modal,
	Notice,
	SelectControl,
	SnackbarList,
	Spinner,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useCopyToClipboard } from '@wordpress/compose';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';

/**
 * Internal dependencies
 */
import * as api from './api';
import DateField from './date-field';

/**
 * Vertical stack built on the stable Flex component.
 *
 * @param {Object}                    props
 * @param {number}                    [props.gap]       Gap in grid units (4px).
 * @param {string}                    [props.className] Extra class names.
 * @param {import("react").ReactNode} props.children    Content.
 */
function Stack( { gap = 3, className, children } ) {
	return (
		<Flex
			direction="column"
			align="stretch"
			gap={ gap }
			className={ className }
		>
			{ children }
		</Flex>
	);
}

/**
 * Horizontal row of controls, left aligned.
 *
 * @param {Object}                    props
 * @param {import("react").ReactNode} props.children Content.
 */
function Row( { children } ) {
	return (
		<Flex justify="flex-start" wrap gap={ 2 }>
			{ children }
		</Flex>
	);
}

/**
 * Card with a heading.
 *
 * @param {Object}                    props
 * @param {string}                    props.title    Card title.
 * @param {import("react").ReactNode} props.children Card body.
 */
function Section( { title, children } ) {
	return (
		<Card>
			<CardHeader>
				<h2 className="pobt-card-title">{ title }</h2>
			</CardHeader>
			<CardBody>{ children }</CardBody>
		</Card>
	);
}

const MODE_OPTIONS = [
	{ value: 'disabled', label: __( 'Disabled', 'planned-outage' ) },
	{ value: 'enabled', label: __( 'Enabled', 'planned-outage' ) },
	{ value: 'scheduled', label: __( 'Scheduled', 'planned-outage' ) },
];

const MODE_HELP = {
	disabled: __( 'The site is live for everyone.', 'planned-outage' ),
	enabled: __(
		'Maintenance is on now for all logged-out visitors.',
		'planned-outage'
	),
	scheduled: __(
		'Maintenance turns on and off automatically during the window below.',
		'planned-outage'
	),
};

const RETRY_OPTIONS = [
	{ value: '0', label: __( 'Pre-Launch (indefinite)', 'planned-outage' ) },
	{ value: '1800', label: __( '30 minutes', 'planned-outage' ) },
	{ value: '3600', label: __( '1 hour', 'planned-outage' ) },
	{ value: '7200', label: __( '2 hours', 'planned-outage' ) },
	{ value: '14400', label: __( '4 hours', 'planned-outage' ) },
	{ value: '28800', label: __( '8 hours', 'planned-outage' ) },
	{ value: '43200', label: __( '12 hours', 'planned-outage' ) },
	{
		value: '86400',
		label: __( '1 day (maximum recommended)', 'planned-outage' ),
	},
];

const TEMPLATE_SOURCE_LABELS = {
	plugin: __( 'Plugin default', 'planned-outage' ),
	theme: __( 'Theme file', 'planned-outage' ),
	'site-editor': __( 'Site Editor (customized)', 'planned-outage' ),
};

/**
 * Builds the editable draft from a REST response.
 *
 * @param {Object} response REST response.
 * @return {Object} Draft values.
 */
function toDraft( response ) {
	const { settings, status } = response;
	return {
		mode: settings.mode,
		retry_after: settings.retry_after,
		allow_bots: settings.allow_bots,
		bypass_enabled: settings.bypass_enabled,
		schedule_start: status.schedule_start_local,
		schedule_end: status.schedule_end_local,
	};
}

function Snackbars() {
	const notices = useSelect(
		( select ) =>
			select( noticesStore )
				.getNotices()
				.filter( ( notice ) => notice.type === 'snackbar' ),
		[]
	);
	const { removeNotice } = useDispatch( noticesStore );
	return (
		<SnackbarList
			className="pobt-snackbars"
			notices={ notices }
			onRemove={ removeNotice }
		/>
	);
}

function StatusNotice( { settings, status } ) {
	if ( status.active ) {
		return (
			<Notice status="warning" isDismissible={ false }>
				{ status.prelaunch
					? __(
							'Pre-launch mode is active. Logged-out visitors see the maintenance page, and the REST API, feeds and sitemaps are closed to them.',
							'planned-outage'
						)
					: __(
							'Maintenance mode is active. Logged-out visitors see the maintenance page.',
							'planned-outage'
						) }
			</Notice>
		);
	}

	if (
		settings.mode === 'scheduled' &&
		status.schedule_status === 'upcoming'
	) {
		return (
			<Notice status="info" isDismissible={ false }>
				{ sprintf(
					/* translators: 1: start date/time, 2: end date/time. */
					__(
						'Maintenance is scheduled from %1$s to %2$s.',
						'planned-outage'
					),
					status.schedule_start_display,
					status.schedule_end_display
				) }
			</Notice>
		);
	}

	return null;
}

function TemplateCard( { status } ) {
	return (
		<Section title={ __( 'Maintenance template', 'planned-outage' ) }>
			<Stack gap={ 3 }>
				{ status.template_source === 'none' ? (
					<Notice status="error" isDismissible={ false }>
						{ __(
							'No maintenance template was found. Add templates/maintenance.html to your theme, or create a template named “maintenance” in the Site Editor.',
							'planned-outage'
						) }
					</Notice>
				) : (
					<p>
						{ sprintf(
							/* translators: %s: where the template comes from. */
							__( 'Using: %s', 'planned-outage' ),
							TEMPLATE_SOURCE_LABELS[ status.template_source ] ||
								status.template_source
						) }
					</p>
				) }
				{ status.template_edit_url && (
					<Row>
						<Button
							__next40pxDefaultSize
							variant="secondary"
							href={ status.template_edit_url }
						>
							{ __(
								'Customize in Site Editor',
								'planned-outage'
							) }
						</Button>
					</Row>
				) }
			</Stack>
		</Section>
	);
}

function BypassLink( { url, onRegenerate, isBusy } ) {
	const { createSuccessNotice } = useDispatch( noticesStore );
	const [ isConfirming, setIsConfirming ] = useState( false );
	const copyRef = useCopyToClipboard( url, () =>
		createSuccessNotice( __( 'Bypass link copied.', 'planned-outage' ), {
			type: 'snackbar',
		} )
	);

	return (
		<Stack gap={ 2 } className="pobt-bypass">
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ __( 'Bypass URL', 'planned-outage' ) }
				value={ url }
				readOnly
				onChange={ () => {} }
				onFocus={ ( event ) => event.target.select() }
				help={ __(
					'Anyone with this link can browse the site normally for 12 hours.',
					'planned-outage'
				) }
			/>
			<Row>
				<Button
					__next40pxDefaultSize
					variant="secondary"
					ref={ copyRef }
				>
					{ __( 'Copy link', 'planned-outage' ) }
				</Button>
				<Button
					__next40pxDefaultSize
					variant="tertiary"
					isDestructive
					isBusy={ isBusy }
					disabled={ isBusy }
					onClick={ () => setIsConfirming( true ) }
				>
					{ __( 'Regenerate link', 'planned-outage' ) }
				</Button>
			</Row>
			{ isConfirming && (
				<Modal
					title={ __( 'Regenerate bypass link?', 'planned-outage' ) }
					size="small"
					onRequestClose={ () => setIsConfirming( false ) }
				>
					<p>
						{ __(
							'The current bypass link will stop working immediately.',
							'planned-outage'
						) }
					</p>
					<Flex justify="flex-end" gap={ 2 }>
						<Button
							__next40pxDefaultSize
							variant="tertiary"
							onClick={ () => setIsConfirming( false ) }
						>
							{ __( 'Cancel', 'planned-outage' ) }
						</Button>
						<Button
							__next40pxDefaultSize
							variant="primary"
							isDestructive
							onClick={ () => {
								setIsConfirming( false );
								onRegenerate();
							} }
						>
							{ __( 'Regenerate', 'planned-outage' ) }
						</Button>
					</Flex>
				</Modal>
			) }
		</Stack>
	);
}

function DurationCard( { status, onReset, isBusy } ) {
	return (
		<Section title={ __( 'Duration tracking', 'planned-outage' ) }>
			<Stack gap={ 3 }>
				<p>
					{ sprintf(
						/* translators: %s: date and time maintenance mode was enabled. */
						__(
							'Maintenance mode was enabled on %s.',
							'planned-outage'
						),
						status.enabled_at_display
					) }
				</p>
				<p className="pobt-muted">
					{ __(
						'If this date is wrong (for example, carried over from a previous outage), reset it.',
						'planned-outage'
					) }
				</p>
				<Row>
					<Button
						__next40pxDefaultSize
						variant="secondary"
						isBusy={ isBusy }
						disabled={ isBusy }
						onClick={ onReset }
					>
						{ __( 'Reset duration tracking', 'planned-outage' ) }
					</Button>
				</Row>
			</Stack>
		</Section>
	);
}

function SeoCard() {
	return (
		<Section title={ __( 'SEO recommendations', 'planned-outage' ) }>
			<ul className="pobt-seo-list">
				<li>
					<strong>
						{ __( 'Under 2 hours:', 'planned-outage' ) }
					</strong>{ ' ' }
					{ __( 'Default settings are fine.', 'planned-outage' ) }
				</li>
				<li>
					<strong>{ __( '2–24 hours:', 'planned-outage' ) }</strong>{ ' ' }
					{ __(
						'Consider enabling search engine access.',
						'planned-outage'
					) }
				</li>
				<li>
					<strong>{ __( 'Over 1 day:', 'planned-outage' ) }</strong>{ ' ' }
					{ __(
						'Always enable search engine access. Extended 503 responses can cause pages to be removed from search indexes.',
						'planned-outage'
					) }
				</li>
			</ul>
			<ExternalLink href="https://developers.google.com/search/docs/crawling-indexing/pause-online-business">
				{ __(
					'Google: pausing or disabling a website',
					'planned-outage'
				) }
			</ExternalLink>
		</Section>
	);
}

export default function App() {
	const [ data, setData ] = useState( null );
	const [ draft, setDraft ] = useState( null );
	const [ errors, setErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( '' );
	const [ loadError, setLoadError ] = useState( '' );
	const { createSuccessNotice, createErrorNotice } =
		useDispatch( noticesStore );

	const apply = useCallback( ( response ) => {
		setData( response );
		setDraft( toDraft( response ) );
		setErrors( {} );
	}, [] );

	useEffect( () => {
		api.fetchSettings()
			.then( apply )
			.catch( ( error ) => setLoadError( error.message ) );
	}, [ apply ] );

	if ( loadError ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ loadError }
			</Notice>
		);
	}

	if ( ! data || ! draft ) {
		return <Spinner />;
	}

	const { settings, status } = data;
	const update = ( changes ) => setDraft( { ...draft, ...changes } );
	const isDirty =
		JSON.stringify( draft ) !== JSON.stringify( toDraft( data ) );

	const run = async ( key, request, successMessage ) => {
		setBusy( key );
		try {
			apply( await request() );
			createSuccessNotice( successMessage, { type: 'snackbar' } );
		} catch ( error ) {
			setErrors( error?.data?.errors || {} );
			createErrorNotice(
				error?.message ||
					__( 'Something went wrong.', 'planned-outage' ),
				{ type: 'snackbar' }
			);
		} finally {
			setBusy( '' );
		}
	};

	const onSave = ( event ) => {
		event.preventDefault();
		run(
			'save',
			() => api.saveSettings( draft ),
			__( 'Settings saved.', 'planned-outage' )
		);
	};

	const showCacheWarning = status.active && status.detected_caches.length > 0;
	const showDuration =
		settings.mode === 'enabled' &&
		settings.retry_after > 0 &&
		status.enabled_at > 0;

	return (
		<Stack gap={ 4 } className="pobt-settings">
			<StatusNotice settings={ settings } status={ status } />

			{ showCacheWarning && (
				<Notice status="warning" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: comma-separated list of detected cache plugins. */
						__(
							'%s detected. Caches are purged automatically when these settings change, but if visitors still see the live site, purge your cache manually.',
							'planned-outage'
						),
						status.detected_caches.join( ', ' )
					) }
				</Notice>
			) }

			<TemplateCard status={ status } />

			<Section title={ __( 'Settings', 'planned-outage' ) }>
				<form onSubmit={ onSave }>
					<Stack gap={ 5 }>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Maintenance mode', 'planned-outage' ) }
							value={ draft.mode }
							options={ MODE_OPTIONS }
							onChange={ ( mode ) => update( { mode } ) }
							help={ errors.mode || MODE_HELP[ draft.mode ] }
						/>

						{ draft.mode === 'scheduled' && (
							<Stack gap={ 3 }>
								<Row>
									<DateField
										label={ __(
											'Start',
											'planned-outage'
										) }
										value={ draft.schedule_start }
										display={
											draft.schedule_start ===
											status.schedule_start_local
												? status.schedule_start_display
												: ''
										}
										error={ errors.schedule_start }
										onChange={ ( value ) =>
											update( {
												schedule_start: value,
											} )
										}
									/>
									<DateField
										label={ __( 'End', 'planned-outage' ) }
										value={ draft.schedule_end }
										display={
											draft.schedule_end ===
											status.schedule_end_local
												? status.schedule_end_display
												: ''
										}
										error={ errors.schedule_end }
										onChange={ ( value ) =>
											update( {
												schedule_end: value,
											} )
										}
									/>
								</Row>
								<p className="pobt-muted">
									{ sprintf(
										/* translators: %s: site timezone name. */
										__(
											'Times are in the site timezone (%s). The Retry-After header counts down to the end time automatically.',
											'planned-outage'
										),
										status.timezone
									) }
								</p>
								{ settings.mode === 'scheduled' &&
									status.schedule_status === 'past' && (
										<p className="pobt-muted">
											{ sprintf(
												/* translators: %s: end date/time. */
												__(
													'The last window ended %s. Set new dates to schedule another outage.',
													'planned-outage'
												),
												status.schedule_end_display
											) }
										</p>
									) }
							</Stack>
						) }

						{ draft.mode === 'enabled' && (
							<SelectControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __(
									'Expected duration',
									'planned-outage'
								) }
								value={ String( draft.retry_after ) }
								options={ RETRY_OPTIONS }
								onChange={ ( value ) =>
									update( {
										retry_after: Number( value ),
									} )
								}
								help={
									errors.retry_after ||
									__(
										'Tells search engines when to check back (Retry-After header). Pre-Launch is for sites that are not live yet: it also closes the REST API, feeds and sitemaps to logged-out visitors.',
										'planned-outage'
									)
								}
							/>
						) }

						{ draft.mode !== 'disabled' && (
							<>
								<ToggleControl
									__nextHasNoMarginBottom
									label={ __(
										'Let search engines crawl the site',
										'planned-outage'
									) }
									help={ __(
										'Verified Google, Bing, Apple, Yandex and Baidu crawlers see the live site while visitors see the maintenance page. Crawlers are verified by reverse DNS, so a faked user agent will not get through.',
										'planned-outage'
									) }
									checked={ draft.allow_bots }
									onChange={ ( allowBots ) =>
										update( { allow_bots: allowBots } )
									}
								/>

								<ToggleControl
									__nextHasNoMarginBottom
									label={ __(
										'Enable a bypass link',
										'planned-outage'
									) }
									help={
										draft.bypass_enabled &&
										! status.bypass_url
											? __(
													'Save to generate the link.',
													'planned-outage'
												)
											: __(
													'A secret link that lets people who are not logged in preview the site during maintenance.',
													'planned-outage'
												)
									}
									checked={ draft.bypass_enabled }
									onChange={ ( enabled ) =>
										update( {
											bypass_enabled: enabled,
										} )
									}
								/>

								{ draft.bypass_enabled && status.bypass_url && (
									<BypassLink
										url={ status.bypass_url }
										isBusy={ busy === 'regenerate' }
										onRegenerate={ () =>
											run(
												'regenerate',
												api.regenerateBypass,
												__(
													'Bypass link regenerated. The previous link no longer works.',
													'planned-outage'
												)
											)
										}
									/>
								) }
							</>
						) }

						<Row>
							<Button
								__next40pxDefaultSize
								variant="primary"
								type="submit"
								isBusy={ busy === 'save' }
								disabled={ !! busy || ! isDirty }
								accessibleWhenDisabled
							>
								{ __( 'Save changes', 'planned-outage' ) }
							</Button>
						</Row>
					</Stack>
				</form>
			</Section>

			{ showDuration && (
				<DurationCard
					status={ status }
					isBusy={ busy === 'reset' }
					onReset={ () =>
						run(
							'reset',
							api.resetTracking,
							__(
								'Duration tracking has been reset.',
								'planned-outage'
							)
						)
					}
				/>
			) }

			{ draft.mode !== 'disabled' && draft.retry_after !== 0 && (
				<SeoCard />
			) }

			<Snackbars />
		</Stack>
	);
}
