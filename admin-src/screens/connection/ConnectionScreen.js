import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Notice, PageHeader, Segmented, useQueryState } from '@emcp/ui';
import { McpSetup } from './McpSetup';
import { ServerRail } from './ServerRail';
import { CloudSection } from './CloudSection';
import { ServicesSection } from './ServicesSection';
import { resultNotice } from './SearchConsoleCard';

const CLOUD_FLAGS = [
	'cloud_connected',
	'cloud_error',
	'cloud_disconnected',
	'cloud_separated',
	'cloud_gateway',
	'synced',
];
const CLOUD_DETAILS = [ 'sync_applied', 'sync_error' ];

// Set by the page Google returns to after a Search Console sign-in.
const GOOGLE_FLAG = 'gsc';

function flagNotice() {
	const q = new URLSearchParams( window.location.search );
	if ( q.has( GOOGLE_FLAG ) ) {
		return resultNotice( q.get( GOOGLE_FLAG ) );
	}
	const stillOn = 'still_on' === q.get( 'cloud_gateway' );
	if ( stillOn && q.get( 'cloud_disconnected' ) ) {
		return [
			'warning',
			__(
				'This site is disconnected from EMCP Cloud, but its Gateway sign-in was in use and is still there. Open MCP and revoke "EMCP Gateway" under Connected apps.',
				'emcp-tools'
			),
		];
	}
	if ( stillOn && q.get( 'cloud_separated' ) ) {
		return [
			'warning',
			__(
				'This site now has its own Cloud identity, but the copied Gateway sign-in was in use and is still there. Open MCP and revoke "EMCP Gateway" under Connected apps, then connect this site to EMCP Cloud.',
				'emcp-tools'
			),
		];
	}
	if ( stillOn ) {
		return [
			'danger',
			__(
				'Gateway access could not be switched off because it was in use. Try again in a minute.',
				'emcp-tools'
			),
		];
	}
	if ( q.get( 'cloud_connected' ) ) {
		return [
			'success',
			__( 'This site is connected to EMCP Cloud.', 'emcp-tools' ),
		];
	}
	if ( q.get( 'cloud_disconnected' ) ) {
		return [
			'info',
			__( 'This site is disconnected from EMCP Cloud.', 'emcp-tools' ),
		];
	}
	if ( q.get( 'cloud_separated' ) ) {
		return [
			'success',
			__(
				'This site now has its own Cloud identity. Connect it to EMCP Cloud below to finish.',
				'emcp-tools'
			),
		];
	}
	if ( 'site_identity_conflict' === q.get( 'cloud_error' ) ) {
		return [
			'danger',
			__(
				'The Cloud identity stored here belongs to another site. Choose "Connect as a separate site" below, then connect again.',
				'emcp-tools'
			),
		];
	}
	if ( q.get( 'cloud_error' ) ) {
		return [
			'danger',
			__(
				'Connecting to EMCP Cloud failed. Please try again.',
				'emcp-tools'
			),
		];
	}
	if ( 'disabled' === q.get( 'cloud_gateway' ) ) {
		return [
			'success',
			__( 'Gateway access is off for this site.', 'emcp-tools' ),
		];
	}
	if ( 'reissued' === q.get( 'cloud_gateway' ) ) {
		return [
			'success',
			__( 'Gateway credential re-issued.', 'emcp-tools' ),
		];
	}
	if ( q.get( 'cloud_gateway' ) ) {
		return [
			'danger',
			__(
				'The gateway credential could not be issued. Reconnect with gateway access switched on, then try again.',
				'emcp-tools'
			),
		];
	}
	if ( 'push' === q.get( 'synced' ) ) {
		return [
			'success',
			__( 'Settings pushed to the cloud.', 'emcp-tools' ),
		];
	}
	if ( 'pull' === q.get( 'synced' ) ) {
		const applied = parseInt( q.get( 'sync_applied' ) || '0', 10 );
		return [
			'success',
			applied > 0
				? sprintf(
						/* translators: %d: number of settings applied. */
						_n(
							'Settings pulled from the cloud: %d setting applied.',
							'Settings pulled from the cloud: %d settings applied.',
							applied,
							'emcp-tools'
						),
						applied
					)
				: __(
						'Settings pulled from the cloud and applied.',
						'emcp-tools'
					),
		];
	}
	if ( 'err' === q.get( 'synced' ) ) {
		return [ 'danger', syncErrorMessage( q.get( 'sync_error' ) || '' ) ];
	}
	return null;
}

/**
 * What went wrong with a settings push or pull, from the handler's error code.
 *
 * @param {string} code WP_Error code passed back by the admin-post handler.
 * @return {string} Notice text.
 */
export function syncErrorMessage( code ) {
	switch ( code ) {
		case 'nothing_pushed':
			return __(
				'There are no settings in EMCP Cloud to pull yet. Open the site whose settings you want to copy, click "Push settings to cloud" there, then pull here.',
				'emcp-tools'
			);
		case 'nothing_applied':
		case 'invalid_blob':
			return __(
				'The settings stored in EMCP Cloud could not be applied to this site. Push them again from the site you want to copy, then pull here.',
				'emcp-tools'
			);
		case 'not_entitled':
		case 'cloud_http_402':
			return __(
				'Settings sync is part of the paid EMCP Cloud plans. Upgrade your plan, then try again.',
				'emcp-tools'
			);
		case 'not_connected':
		case 'cloud_http_401':
			return __(
				'This site is no longer signed in to EMCP Cloud. Reconnect it, then try again.',
				'emcp-tools'
			);
		default:
			return code
				? sprintf(
						/* translators: %s: error code. */
						__(
							'Settings sync failed (%s). EMCP Cloud may be busy: please try again in a minute.',
							'emcp-tools'
						),
						code
					)
				: __(
						'Settings sync failed. Please try again in a minute.',
						'emcp-tools'
					);
	}
}

export function ConnectionScreen( { data } ) {
	const [ fromCloud ] = useState( () =>
		CLOUD_FLAGS.some( ( f ) =>
			new URLSearchParams( window.location.search ).has( f )
		)
	);
	const [ section, setSection ] = useQueryState(
		'section',
		fromCloud ? 'cloud' : 'mcp'
	);
	const [ apps, setApps ] = useState( data.apps );
	// Saved in the rail, read by the wizard: OAuth state and the public URLs.
	const [ live, setLive ] = useState( {
		oauth: data.oauth,
		endpoint: data.endpoint,
		siteUrl: data.siteUrl,
	} );
	const [ notice ] = useState( flagNotice );
	// A result is shown once: after a refresh it could say the opposite of what is true.
	useEffect( () => {
		const url = new URL( window.location.href );
		if ( ! fromCloud && ! url.searchParams.has( GOOGLE_FLAG ) ) {
			return;
		}
		[ ...CLOUD_FLAGS, ...CLOUD_DETAILS, GOOGLE_FLAG ].forEach( ( f ) =>
			url.searchParams.delete( f )
		);
		url.searchParams.set( 'section', section );
		window.history.replaceState( window.history.state, '', url.toString() );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- once, on arrival.
	}, [] );
	const options = [
		{ value: 'mcp', label: __( 'MCP', 'emcp-tools' ) },
		{ value: 'cloud', label: __( 'Cloud', 'emcp-tools' ) },
		{ value: 'services', label: __( '3rd-party services', 'emcp-tools' ) },
	];
	return (
		<div className="eui-conn">
			<PageHeader
				title={ __( 'Connection', 'emcp-tools' ) }
				description={ __(
					'Connect an AI client to this site in four steps.',
					'emcp-tools'
				) }
				actions={
					<Segmented
						label={ __( 'Section', 'emcp-tools' ) }
						value={ section }
						onChange={ setSection }
						options={ options }
					/>
				}
			/>
			{ notice && <Notice tone={ notice[ 0 ] }>{ notice[ 1 ] }</Notice> }
			{ /* Kept mounted while hidden: the open setup and a one-time password survive a section switch. */ }
			<div className="eui-conn__grid" hidden={ 'mcp' !== section }>
				<div className="eui-conn__main">
					<McpSetup data={ { ...data, ...live, apps } } />
				</div>
				<ServerRail
					data={ data }
					apps={ apps }
					setApps={ setApps }
					onSaved={ ( res ) =>
						setLive( {
							oauth: res.oauth,
							endpoint: res.endpoint || live.endpoint,
							siteUrl: res.siteUrl || live.siteUrl,
						} )
					}
				/>
			</div>
			{ 'cloud' === section && <CloudSection data={ data } /> }
			{ 'services' === section && <ServicesSection data={ data } /> }
		</div>
	);
}
