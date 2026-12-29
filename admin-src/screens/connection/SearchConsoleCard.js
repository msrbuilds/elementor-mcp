import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	Badge,
	Button,
	Card,
	CopyField,
	Field,
	Notice,
	Select,
	Skeleton,
	TextInput,
	errorMessage,
	request,
	useConfirm,
	useToast,
} from '@emcp/ui';

const API = '/emcp-tools/v1/admin/search-console';
const defaultNavigate = ( url ) => window.location.assign( url );

/** What a person agrees to. Shown before Google opens. */
export const NOTICE = () =>
	__(
		'When you connect, AI agents you allow can read this Search Console property: search terms people typed into Google, page addresses, clicks and positions, index and crawl status, rich result checks and sitemaps. The answers go to the AI client you connected and the company that runs its AI model, and through the EMCP Cloud Gateway if you use it. EMCP Tools can only read. You can disconnect at any time.',
		'emcp-tools'
	);

/**
 * The message for `?gsc=`, which the page Google returns to adds.
 *
 * @param {string} code Result code.
 * @return {string[]} Notice tone and text.
 */
export function resultNotice( code ) {
	const again = {
		connected: [
			'success',
			__( 'Your Google account is connected.', 'emcp-tools' ),
		],
		invalid_state: __(
			'This Google sign-in is not valid any more. Connect again.',
			'emcp-tools'
		),
		access_denied: __(
			'Google access was not allowed, so nothing changed.',
			'emcp-tools'
		),
		invalid_client: __(
			'Google does not accept this client ID and secret. Copy them from Google Cloud again.',
			'emcp-tools'
		),
		wrong_scope: __(
			'Google did not give exactly the read-only Search Console access. Connect again and tick only that box.',
			'emcp-tools'
		),
		no_refresh_token: __(
			'Google gave no lasting access. Connect again.',
			'emcp-tools'
		),
		not_saved: __(
			'The database did not store the connection. Try again.',
			'emcp-tools'
		),
		pro_required: __(
			'Search Console needs an active EMCP Tools Pro licence.',
			'emcp-tools'
		),
	};
	const found = Object.hasOwn( again, code )
		? again[ code ]
		: __(
				'Connecting to Google failed. Try again in a minute.',
				'emcp-tools'
			);
	return Array.isArray( found ) ? found : [ 'danger', found ];
}

const propertyName = ( id ) =>
	id.startsWith( 'sc-domain:' )
		? sprintf(
				/* translators: %s: domain name. */
				__( '%s (domain)', 'emcp-tools' ),
				id.slice( 10 )
			)
		: id;

const day = ( seconds ) =>
	new Date( seconds * 1000 ).toLocaleDateString( undefined, {
		dateStyle: 'medium',
	} );

const GoogleLink = ( { href, children } ) => (
	<a href={ href } target="_blank" rel="noopener noreferrer">
		{ children }
	</a>
);

function ReturnAddress( { value } ) {
	return (
		<CopyField
			value={ value }
			label={ __( 'Return address', 'emcp-tools' ) }
		/>
	);
}

function ClientForm( { state, busy, onSave, onCancel } ) {
	const [ id, setId ] = useState( '' );
	const [ secret, setSecret ] = useState( '' );
	const submit = ( e ) => {
		e.preventDefault();
		onSave( { client_id: id, client_secret: secret } );
	};
	return (
		<>
			<p className="eui-conn__muted">
				{ __(
					'Let AI agents read your Search Console data through a Google Cloud project of your own. It is free and takes about ten minutes.',
					'emcp-tools'
				) }
			</p>
			<ol className="eui-conn__gsc-steps">
				<li>
					<GoogleLink href="https://console.cloud.google.com/projectcreate">
						{ __( 'Create a Google Cloud project', 'emcp-tools' ) }
					</GoogleLink>
				</li>
				<li>
					<GoogleLink href="https://console.cloud.google.com/apis/library/searchconsole.googleapis.com">
						{ __(
							'Enable the Google Search Console API',
							'emcp-tools'
						) }
					</GoogleLink>
				</li>
				<li>
					<GoogleLink href="https://console.cloud.google.com/auth/audience">
						{ __( 'Set up the audience', 'emcp-tools' ) }
					</GoogleLink>
					{ ': ' }
					{ __(
						'choose External, then "Publish app". In Testing mode Google ends the sign-in after seven days.',
						'emcp-tools'
					) }
				</li>
				<li>
					<GoogleLink href="https://console.cloud.google.com/auth/clients">
						{ __( 'Create a client', 'emcp-tools' ) }
					</GoogleLink>
					{ ': ' }
					{ __(
						'type "Web application", with this address under "Authorized redirect URIs" (not under JavaScript origins):',
						'emcp-tools'
					) }
					<ReturnAddress value={ state.redirect_uri } />
				</li>
				<li>
					{ __(
						'Paste the client ID and secret here.',
						'emcp-tools'
					) }
				</li>
			</ol>
			<form className="eui-conn__gsc-form" onSubmit={ submit }>
				<Field label={ __( 'Client ID', 'emcp-tools' ) }>
					{ ( a11y ) => (
						<TextInput
							{ ...a11y }
							autoComplete="off"
							spellCheck={ false }
							value={ id }
							onChange={ ( e ) => setId( e.target.value ) }
						/>
					) }
				</Field>
				<Field
					label={ __( 'Client secret', 'emcp-tools' ) }
					help={ __( 'Stored encrypted.', 'emcp-tools' ) }
				>
					{ ( a11y ) => (
						<TextInput
							{ ...a11y }
							type="password"
							autoComplete="off"
							value={ secret }
							onChange={ ( e ) => setSecret( e.target.value ) }
						/>
					) }
				</Field>
				<div className="eui-conn__actions">
					<Button
						type="submit"
						variant="primary"
						disabled={ busy || ! id.trim() || ! secret.trim() }
					>
						{ __( 'Save client', 'emcp-tools' ) }
					</Button>
					{ onCancel && (
						<Button variant="ghost" onClick={ onCancel }>
							{ __( 'Cancel', 'emcp-tools' ) }
						</Button>
					) }
				</div>
			</form>
		</>
	);
}

function PropertyPicker( { current, busy, onChoose, onCancel, onDead } ) {
	const [ list, setList ] = useState( null );
	const [ value, setValue ] = useState( '' );
	const [ error, setError ] = useState( '' );
	const [ attempt, setAttempt ] = useState( 0 );
	useEffect( () => {
		let live = true;
		request( API + '/properties' )
			.then( ( res ) => {
				if ( live ) {
					const ids = res.properties.map( ( p ) => p.id );
					setList( res.properties );
					setValue(
						[ current, res.suggested, ids[ 0 ] ].find( ( p ) =>
							ids.includes( p )
						) || ''
					);
				}
			} )
			.catch( ( e ) => {
				if ( live ) {
					setError( errorMessage( e ) );
					// The connection itself is the problem: show its own state.
					if (
						[ 'reconnect_required', 'site_copied' ].includes(
							e?.code
						)
					) {
						onDead();
					}
				}
			} );
		return () => {
			live = false;
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps -- onDead is new on every render.
	}, [ current, attempt ] );
	if ( error ) {
		return (
			<Notice
				tone="danger"
				actions={
					<Button
						size="sm"
						onClick={ () => {
							setError( '' );
							setAttempt( attempt + 1 );
						} }
					>
						{ __( 'Try again', 'emcp-tools' ) }
					</Button>
				}
			>
				{ error }
			</Notice>
		);
	}
	if ( ! list ) {
		return (
			<Skeleton
				lines={ 2 }
				label={ __( 'Loading your properties', 'emcp-tools' ) }
			/>
		);
	}
	if ( ! list.length ) {
		return (
			<Notice tone="warning">
				{ __(
					'This Google account has no website in Search Console. Add this site there, or disconnect and connect another account.',
					'emcp-tools'
				) }
			</Notice>
		);
	}
	return (
		<div className="eui-conn__gsc-form">
			<Field
				label={ __( 'Property', 'emcp-tools' ) }
				help={ __(
					'AI agents read this one property through this tool. Other administrators who manage EMCP Tools can see this list and choose another property.',
					'emcp-tools'
				) }
			>
				{ ( a11y ) => (
					<Select
						{ ...a11y }
						value={ value }
						onChange={ setValue }
						options={ list.map( ( p ) => ( {
							value: p.id,
							label: propertyName( p.id ),
						} ) ) }
					/>
				) }
			</Field>
			<div className="eui-conn__actions">
				<Button
					variant="primary"
					disabled={ busy }
					onClick={ () => onChoose( value ) }
				>
					{ __( 'Use this property', 'emcp-tools' ) }
				</Button>
				{ onCancel && (
					<Button variant="ghost" onClick={ onCancel }>
						{ __( 'Cancel', 'emcp-tools' ) }
					</Button>
				) }
			</div>
		</div>
	);
}

/**
 * Search Console through the site owner's own Google connection (#219).
 *
 * @param {Object}                props
 * @param {Object}                props.initial  State from the server; holds no secret.
 * @param {(url: string) => void} props.navigate Opens Google during sign-in.
 */
export function SearchConsoleCard( { initial, navigate = defaultNavigate } ) {
	const toast = useToast();
	const confirm = useConfirm();
	const [ state, setState ] = useState( initial );
	const [ busy, setBusy ] = useState( false );
	const [ editing, setEditing ] = useState( '' ); // 'client' or 'property'.

	const send = async ( path, method, data, done ) => {
		setBusy( true );
		try {
			const res = await request( API + path, { method, data } );
			setState( res );
			setEditing( '' );
			done?.( res );
		} catch ( e ) {
			toast.error( errorMessage( e ) );
		} finally {
			setBusy( false );
		}
	};
	const connect = () =>
		send( '/connect', 'POST', {}, ( res ) => navigate( res.url ) );
	const disconnect = async ( revoke ) => {
		const ok = await confirm( {
			title: __( 'Disconnect Search Console?', 'emcp-tools' ),
			message: revoke
				? __(
						'The sign-in and the client are removed from this site, and Google ends the access. Every other site that uses the same Google Cloud project and account loses it too.',
						'emcp-tools'
					)
				: __(
						'The sign-in and the client are removed from this site. AI agents can no longer read Search Console here. Google still lists the access in your Google Account until you remove it there.',
						'emcp-tools'
					),
			confirmLabel: __( 'Disconnect', 'emcp-tools' ),
			tone: 'danger',
		} );
		if ( ok ) {
			send( '', 'DELETE', { confirm: true, revoke }, ( res ) => {
				if ( revoke && ! res.revoked ) {
					toast.error(
						__(
							'Removed from this site, but Google did not confirm the end of the access. Remove it in your Google account under third-party connections.',
							'emcp-tools'
						)
					);
				} else {
					toast.success(
						__( 'Search Console is disconnected.', 'emcp-tools' )
					);
				}
			} );
		}
	};
	const removal = (
		<Button
			variant="ghost"
			disabled={ busy }
			onClick={ () => disconnect( false ) }
		>
			{ __( 'Disconnect', 'emcp-tools' ) }
		</Button>
	);

	let badge = null;
	let body;
	if ( ! state.supported ) {
		body = (
			<Notice tone="info">
				{ __(
					'Search Console cannot be connected on a WordPress network yet.',
					'emcp-tools'
				) }
			</Notice>
		);
	} else if ( ! state.licensed ) {
		body = (
			<>
				<Notice tone="info">
					{ __(
						'Search Console needs an active EMCP Tools Pro licence. The saved connection is not used.',
						'emcp-tools'
					) }
				</Notice>
				{ state.client_saved && (
					<div className="eui-conn__actions">{ removal }</div>
				) }
			</>
		);
	} else if (
		! state.client_saved ||
		state.client_problem ||
		'client' === editing
	) {
		body = (
			<>
				{ state.client_problem && (
					<Notice tone="warning">
						{ __(
							'The saved client ID and secret do not work any more: Google refuses them, or this site can no longer read them. Enter them again, or create a new client in Google Cloud.',
							'emcp-tools'
						) }
					</Notice>
				) }
				<ClientForm
					state={ state }
					busy={ busy }
					onSave={ ( data ) => send( '/client', 'POST', data ) }
					onCancel={
						state.client_saved && ! state.client_problem
							? () => setEditing( '' )
							: undefined
					}
				/>
				{ state.client_problem && (
					<div className="eui-conn__actions">{ removal }</div>
				) }
			</>
		);
	} else if ( ! state.connected ) {
		body = (
			<>
				<p>{ NOTICE() }</p>
				<div className="eui-conn__actions">
					<Button
						variant="primary"
						disabled={ busy }
						onClick={ connect }
					>
						{ __( 'Connect Google account', 'emcp-tools' ) }
					</Button>
					<Button
						variant="ghost"
						disabled={ busy }
						onClick={ () => setEditing( 'client' ) }
					>
						{ __( 'Change client', 'emcp-tools' ) }
					</Button>
				</div>
			</>
		);
	} else if ( state.problem ) {
		badge = (
			<Badge kind="status" value="warning">
				{ __( 'Reconnect needed', 'emcp-tools' ) }
			</Badge>
		);
		body = (
			<>
				{ 'site_copied' === state.problem ? (
					<>
						<Notice tone="warning">
							{ __(
								'This connection was made for another address, so this copy of the site does not use it. To connect here, first add this return address to the client in Google Cloud:',
								'emcp-tools'
							) }
						</Notice>
						<ReturnAddress value={ state.redirect_uri } />
					</>
				) : (
					<Notice tone="warning">
						{ state.testing_mode
							? __(
									'The sign-in has ended: the Google Cloud app is in Testing mode, where Google ends it after seven days. Publish the app in Google Cloud, then connect again.',
									'emcp-tools'
								)
							: __(
									'Google does not accept the saved sign-in any more. Connect again.',
									'emcp-tools'
								) }
					</Notice>
				) }
				<p>{ NOTICE() }</p>
				<div className="eui-conn__actions">
					<Button
						variant="primary"
						disabled={ busy }
						onClick={ connect }
					>
						{ __( 'Connect again', 'emcp-tools' ) }
					</Button>
					<Button
						variant="ghost"
						disabled={ busy }
						onClick={ () => setEditing( 'client' ) }
					>
						{ __( 'Change client', 'emcp-tools' ) }
					</Button>
					{ removal }
				</div>
			</>
		);
	} else {
		const picking = ! state.property || 'property' === editing;
		badge = ! state.property ? (
			<Badge kind="status" value="warning">
				{ __( 'Choose a property', 'emcp-tools' ) }
			</Badge>
		) : (
			<Badge kind="status" value="success">
				{ __( 'Connected', 'emcp-tools' ) }
			</Badge>
		);
		body = (
			<>
				{ state.testing_mode && (
					<Notice tone="warning">
						{ sprintf(
							/* translators: %s: date. */
							__(
								'The Google Cloud app is in Testing mode, so this sign-in ends on %s. Publish the app in Google Cloud, then connect again.',
								'emcp-tools'
							),
							day( state.expires_at )
						) }
					</Notice>
				) }
				{ picking ? (
					<PropertyPicker
						current={ state.property }
						busy={ busy }
						onDead={ () =>
							request( API )
								.then( setState )
								.catch( () => {} )
						}
						onChoose={ ( property ) =>
							send( '/property', 'POST', { property } )
						}
						onCancel={
							state.property ? () => setEditing( '' ) : undefined
						}
					/>
				) : (
					<div className="eui-conn__account-row">
						<span className="eui-conn__account-text">
							<strong className="eui-conn__account-name">
								{ propertyName( state.property ) }
							</strong>
							<span className="eui-conn__muted">
								{ sprintf(
									/* translators: %s: date. */
									__(
										'Read-only, connected %s',
										'emcp-tools'
									),
									day( state.connected_at )
								) }
							</span>
						</span>
						<Button
							disabled={ busy }
							onClick={ () => setEditing( 'property' ) }
						>
							{ __( 'Change', 'emcp-tools' ) }
						</Button>
					</div>
				) }
				{ ! picking && ! state.tool_enabled && (
					<Notice
						tone="info"
						actions={
							<a
								className="eui-conn__link"
								href={ state.tools_url }
							>
								{ __( 'Open Tools', 'emcp-tools' ) }
							</a>
						}
					>
						{ __(
							'AI agents cannot use it yet: turn on Search Console Read on the Tools screen, then reconnect your AI client.',
							'emcp-tools'
						) }
					</Notice>
				) }
				<div className="eui-conn__actions">
					{ state.testing_mode && (
						<Button disabled={ busy } onClick={ connect }>
							{ __( 'Connect again', 'emcp-tools' ) }
						</Button>
					) }
					{ removal }
					<Button
						variant="ghost"
						disabled={ busy }
						onClick={ () => disconnect( true ) }
					>
						{ __(
							'Disconnect and end Google access',
							'emcp-tools'
						) }
					</Button>
				</div>
			</>
		);
	}
	return (
		<Card
			title={ __( 'Google Search Console', 'emcp-tools' ) }
			actions={ badge }
		>
			<div className="eui-conn__gsc">{ body }</div>
		</Card>
	);
}
