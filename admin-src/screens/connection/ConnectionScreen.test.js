import { act, render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import { AppProviders } from '@emcp/ui';
import { ConnectionScreen } from './ConnectionScreen';
import { data as setupData } from './fixture';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const data = {
	...setupData,
	status: {
		adapter: 'official',
		abilitiesApi: true,
		serverEnabled: true,
		toolsEnabled: 116,
		toolsTotal: 191,
	},
	advanced: {
		server_enabled: true,
		oauth_enabled: true,
		strict_schemas: false,
		public_base_url: '',
	},
	detectedBaseUrl: 'https://ex.test',
	services: [
		{
			key: 'emcp_tools_unsplash_access_key',
			label: 'Unsplash',
			group: 'stock',
			secret: true,
			hasValue: true,
			fromConstant: false,
			value: '',
			hint: '',
			url: '',
		},
		{
			key: 'emcp_tools_pexels_api_key',
			label: 'Pexels',
			group: 'stock',
			secret: true,
			hasValue: false,
			fromConstant: true,
			value: '',
			hint: '',
			url: '',
		},
		{
			key: 'emcp_tools_wpcli_command',
			label: 'WP-CLI command',
			group: 'wpcli',
			secret: false,
			hasValue: false,
			fromConstant: false,
			value: '',
			hint: '',
			url: '',
		},
	],
	cloud: {
		connected: false,
		healthy: false,
		baseUrl: 'https://cloud.test',
		gateway: false,
		connectAction: 'emcp_tools_cloud_connect',
		connectNonce: 'cn',
		disconnectUrl: '/d',
		reissueUrl: '/r',
		sync: null,
	},
	adminPostUrl: '/wp-admin/admin-post.php',
};

function mount( url = '/wp-admin/admin.php?page=emcp-tools-connection' ) {
	window.history.replaceState( {}, '', url );
	return render(
		<AppProviders>
			<ConnectionScreen data={ data } />
		</AppProviders>
	);
}

describe( 'ConnectionScreen', () => {
	beforeEach( () => {
		apiFetch.mockReset();
		apiFetch.mockResolvedValue( {
			setup_id: 'set_1',
			token: 't',
			since: 1,
			expires: 2,
		} );
	} );

	it( 'shows server status and the endpoint', () => {
		mount();
		const rail = screen.getByRole( 'region', { name: 'Server status' } );
		expect( within( rail ).getByText( 'All good' ) ).toBeInTheDocument();
		expect( within( rail ).getByText( '116 / 191' ) ).toBeInTheDocument();
		expect( within( rail ).getByText( data.endpoint ) ).toBeInTheDocument();
	} );

	it( 'lists recent sign-in events under the connected apps (#209)', () => {
		window.history.replaceState(
			{},
			'',
			'/wp-admin/admin.php?page=emcp-tools-connection'
		);
		render(
			<AppProviders>
				<ConnectionScreen
					data={ {
						...data,
						oauthEvents: [
							{
								when: '2026-11-28 10:01',
								stage: 'authorize',
								result: 'unknown_client',
								client: 'abcd1234',
								agent: 'Codex',
							},
							{
								when: '2026-11-28 10:00',
								stage: 'register',
								result: 'ok',
								client: 'abcd1234',
								agent: 'Codex',
							},
						],
					} }
				/>
			</AppProviders>
		);
		const apps = screen.getByRole( 'region', { name: 'Connected apps' } );
		expect(
			within( apps ).getByText( 'Recent sign-in events' )
		).toBeInTheDocument();
		expect(
			within( apps ).getByText( /Unknown app at sign-in/ )
		).toBeInTheDocument();
		expect( within( apps ).getByText( /Registered/ ) ).toBeInTheDocument();
		expect(
			within( apps ).getAllByText( /reported as Codex/ )
		).toHaveLength( 2 );
		expect( within( apps ).getAllByText( /abcd1234/ ) ).toHaveLength( 2 );
	} );

	it( 'shows no event list when there are no events', () => {
		mount();
		expect(
			screen.queryByText( 'Recent sign-in events' )
		).not.toBeInTheDocument();
	} );

	it( 'names another plugin copy of the MCP Adapter and offers the official one', () => {
		window.history.replaceState(
			{},
			'',
			'/wp-admin/admin.php?page=emcp-tools-connection'
		);
		render(
			<AppProviders>
				<ConnectionScreen
					data={ {
						...data,
						status: {
							...data.status,
							adapter: 'external',
							adapterCopy: {
								plugin: 'ameliabooking',
								version: '0.5.0',
								ours: false,
							},
							adapterAction: {
								label: 'Install and activate MCP Adapter',
								url: 'http://example.test/wp-admin/admin-post.php?action=emcp_tools_install_mcp_adapter',
							},
						},
					} }
				/>
			</AppProviders>
		);
		const rail = screen.getByRole( 'region', { name: 'Server status' } );
		expect(
			within( rail ).getByText( 'Copy from ameliabooking 0.5.0' )
		).toBeInTheDocument();
		expect(
			within( rail ).getByRole( 'link', {
				name: 'Install and activate MCP Adapter',
			} )
		).toHaveAttribute(
			'href',
			'http://example.test/wp-admin/admin-post.php?action=emcp_tools_install_mcp_adapter'
		);
		expect(
			within( rail ).queryByText( /Optional: the built-in copy works/ )
		).not.toBeInTheDocument();
	} );

	it( 'offers the official MCP Adapter as an option while the built-in copy serves', () => {
		window.history.replaceState(
			{},
			'',
			'/wp-admin/admin.php?page=emcp-tools-connection'
		);
		render(
			<AppProviders>
				<ConnectionScreen
					data={ {
						...data,
						status: {
							...data.status,
							adapter: 'bundled',
							adapterAction: {
								label: 'Install and activate MCP Adapter',
								url: 'http://example.test/wp-admin/admin-post.php?action=emcp_tools_install_mcp_adapter',
								optional: true,
							},
						},
					} }
				/>
			</AppProviders>
		);
		const rail = screen.getByRole( 'region', { name: 'Server status' } );
		expect(
			within( rail ).getByText( /Optional: the built-in copy works/ )
		).toBeInTheDocument();
		expect(
			within( rail ).getByRole( 'link', {
				name: 'Install and activate MCP Adapter',
			} )
		).toBeInTheDocument();
	} );

	it( 'explains an empty connected apps list', () => {
		window.history.replaceState(
			{},
			'',
			'/wp-admin/admin.php?page=emcp-tools-connection'
		);
		render(
			<AppProviders>
				<ConnectionScreen data={ { ...data, apps: [] } } />
			</AppProviders>
		);
		expect( screen.getByText( /No apps yet/ ) ).toBeInTheDocument();
	} );

	it( 'saves advanced settings as a diff', async () => {
		apiFetch.mockResolvedValueOnce( {
			advanced: { ...data.advanced, strict_schemas: true },
			status: data.status,
			oauth: data.oauth,
			ignored: [],
		} );
		mount();
		await userEvent.click(
			screen.getByRole( 'switch', { name: 'OpenAI-strict schemas' } )
		);
		await userEvent.click( screen.getByRole( 'button', { name: 'Save' } ) );
		expect( apiFetch ).toHaveBeenCalledWith(
			expect.objectContaining( {
				path: '/emcp-tools/v1/admin/connection/advanced',
				data: { strict_schemas: true },
			} )
		);
	} );

	it( 'removing an app asks first', async () => {
		apiFetch.mockResolvedValue( { apps: [] } );
		mount();
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Remove Old app' } )
		);
		const dialog = await screen.findByRole( 'dialog', {
			name: 'Remove Old app?',
		} );
		await userEvent.click(
			within( dialog ).getByRole( 'button', { name: 'Remove' } )
		);
		expect( apiFetch ).toHaveBeenCalledWith(
			expect.objectContaining( {
				path: '/emcp-tools/v1/admin/connection/oauth-clients/cl_1',
				method: 'DELETE',
			} )
		);
	} );

	it( 'services keep masked secrets, lock constants and clear on request', async () => {
		apiFetch.mockResolvedValue( { services: data.services, ignored: [] } );
		mount(
			'/wp-admin/admin.php?page=emcp-tools-connection&section=services'
		);
		expect( screen.getByLabelText( 'Pexels' ) ).toBeDisabled();
		expect(
			screen.getByText( 'Set in wp-config.php' )
		).toBeInTheDocument();
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Clear Unsplash' } )
		);
		await userEvent.type( screen.getByLabelText( 'WP-CLI command' ), 'wp' );
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Save changes' } )
		);
		expect( apiFetch ).toHaveBeenLastCalledWith(
			expect.objectContaining( {
				path: '/emcp-tools/v1/admin/connection/services',
				data: {
					values: {
						emcp_tools_unsplash_access_key: null,
						emcp_tools_wpcli_command: 'wp',
					},
				},
			} )
		);
	} );

	it( 'pulling settings from the cloud asks first', async () => {
		window.history.replaceState(
			{},
			'',
			'/wp-admin/admin.php?page=emcp-tools-connection&section=cloud'
		);
		const cloud = {
			...data.cloud,
			connected: true,
			healthy: true,
			sync: { entitled: true, nonce: 'sn', billingUrl: '/b' },
		};
		render(
			<AppProviders>
				<ConnectionScreen data={ { ...data, cloud } } />
			</AppProviders>
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Pull settings from cloud' } )
		);
		const dialog = await screen.findByRole( 'dialog', {
			name: /overwrite this site/,
		} );
		await userEvent.click(
			within( dialog ).getByRole( 'button', { name: 'Cancel' } )
		);
		expect( screen.queryByRole( 'dialog' ) ).not.toBeInTheDocument();
	} );

	it( 'turning OAuth on in the rail unlocks the OAuth card', async () => {
		apiFetch.mockImplementation( ( { path } ) =>
			Promise.resolve(
				path.endsWith( '/advanced' )
					? {
							advanced: { ...data.advanced, oauth_enabled: true },
							status: data.status,
							oauth: { available: true, enabled: true },
							ignored: [],
							endpoint: data.endpoint,
							siteUrl: data.siteUrl,
						}
					: { setup_id: 'set_1', token: 't', since: 1, expires: 2 }
			)
		);
		window.history.replaceState(
			{},
			'',
			'/wp-admin/admin.php?page=emcp-tools-connection&client=claude-desktop'
		);
		render(
			<AppProviders>
				<ConnectionScreen
					data={ {
						...data,
						oauth: { available: true, enabled: false },
						advanced: { ...data.advanced, oauth_enabled: false },
					} }
				/>
			</AppProviders>
		);
		expect( screen.getByRole( 'radio', { name: /OAuth/ } ) ).toBeDisabled();
		await userEvent.click(
			screen.getByRole( 'switch', { name: 'OAuth sign-in' } )
		);
		await userEvent.click( screen.getByRole( 'button', { name: 'Save' } ) );
		expect(
			await screen.findByRole( 'radio', { name: /OAuth/ } )
		).toBeEnabled();
	} );

	it( 'services show what the server saved', async () => {
		apiFetch.mockResolvedValue( {
			services: data.services.map( ( f ) =>
				'emcp_tools_unsplash_access_key' === f.key
					? { ...f, hasValue: false }
					: f
			),
			ignored: [],
		} );
		mount(
			'/wp-admin/admin.php?page=emcp-tools-connection&section=services'
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Clear Unsplash' } )
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Save changes' } )
		);
		await act( async () => {} );
		expect(
			screen.queryByRole( 'button', { name: 'Clear Unsplash' } )
		).not.toBeInTheDocument();
	} );

	it( 'switching sections keeps the open setup', async () => {
		mount(
			'/wp-admin/admin.php?page=emcp-tools-connection&client=claude-desktop&method=oauth'
		);
		await act( async () => {} );
		await userEvent.click(
			screen.getByRole( 'radio', { name: '3rd-party services' } )
		);
		await userEvent.click( screen.getByRole( 'radio', { name: 'MCP' } ) );
		await act( async () => {} );
		expect(
			apiFetch.mock.calls.filter( ( [ a ] ) =>
				a.path.endsWith( '/setup' )
			)
		).toHaveLength( 1 );
	} );

	it( 'a Cloud redirect flag opens the Cloud section with a notice', () => {
		mount(
			'/wp-admin/admin.php?page=emcp-tools-connection&cloud_connected=1'
		);
		expect( screen.getByRole( 'radio', { name: 'Cloud' } ) ).toBeChecked();
		expect(
			screen.getByText( /connected to EMCP Cloud/ )
		).toBeInTheDocument();
		expect(
			screen.getByRole( 'button', { name: 'Connect to EMCP Cloud' } )
		).toBeInTheDocument();
	} );

	it( 'says what to do next after a site got its own identity', () => {
		mount(
			'/wp-admin/admin.php?page=emcp-tools-connection&cloud_separated=1'
		);
		expect( screen.getByRole( 'radio', { name: 'Cloud' } ) ).toBeChecked();
		expect(
			screen.getByText( /now has its own Cloud identity/ )
		).toBeInTheDocument();
		expect(
			screen.getByRole( 'button', { name: 'Connect to EMCP Cloud' } )
		).toBeInTheDocument();
	} );

	it( 'does not ask to retry a copied identity', () => {
		mount(
			'/wp-admin/admin.php?page=emcp-tools-connection&cloud_error=site_identity_conflict'
		);
		expect( screen.queryByText( /Please try again/ ) ).toBeNull();
		expect(
			screen.getByText( /belongs to another site/ )
		).toBeInTheDocument();
	} );

	it( 'says when gateway access could not be switched off', () => {
		mount(
			'/wp-admin/admin.php?page=emcp-tools-connection&cloud_gateway=still_on'
		);
		expect(
			screen.getByText( /could not be switched off/ )
		).toBeInTheDocument();
	} );

	it.each( [
		[ 'cloud_disconnected', /is disconnected from EMCP Cloud/ ],
		[ 'cloud_separated', /has its own Cloud identity/ ],
	] )( 'warns when %s left the gateway sign-in behind', ( flag, text ) => {
		mount(
			`/wp-admin/admin.php?page=emcp-tools-connection&${ flag }=1&cloud_gateway=still_on`
		);
		expect( screen.getByText( text ) ).toBeInTheDocument();
		expect(
			screen.getByText( /revoke "EMCP Gateway" under Connected apps/i )
		).toBeInTheDocument();
	} );

	it( 'shows a result once and stays on the Cloud section', () => {
		mount(
			'/wp-admin/admin.php?page=emcp-tools-connection&cloud_connected=1#emcp-conn-main'
		);
		const q = new URLSearchParams( window.location.search );
		expect( q.has( 'cloud_connected' ) ).toBe( false );
		expect( q.get( 'section' ) ).toBe( 'cloud' );
		expect( q.get( 'page' ) ).toBe( 'emcp-tools-connection' );
		expect(
			screen.getByText( /connected to EMCP Cloud/ )
		).toBeInTheDocument();
	} );

	it( 'shows the result of a Google sign-in once, on the services section', () => {
		mount(
			'/wp-admin/admin.php?page=emcp-tools-connection&section=services&gsc=connected'
		);
		expect(
			screen.getByText( 'Your Google account is connected.' )
		).toBeInTheDocument();
		const q = new URLSearchParams( window.location.search );
		expect( q.has( 'gsc' ) ).toBe( false );
		expect( q.get( 'section' ) ).toBe( 'services' );
	} );

	it.each( [
		[ '&section=services&gsc=constructor', /Connecting to Google failed/ ],
		[ '&cloud_error=x', /Connecting to EMCP Cloud failed/ ],
	] )( 'shows a failure as an alert (%s)', ( query, text ) => {
		mount( '/wp-admin/admin.php?page=emcp-tools-connection' + query );
		expect( screen.getByRole( 'alert' ) ).toHaveTextContent( text );
	} );

	it( 'tells the admin when the JetEngine MCP server is on', () => {
		window.history.replaceState(
			{},
			'',
			'/wp-admin/admin.php?page=emcp-tools-connection'
		);
		render(
			<AppProviders>
				<ConnectionScreen
					data={ {
						...data,
						status: { ...data.status, jetengineMcp: true },
					} }
				/>
			</AppProviders>
		);
		const rail = screen.getByRole( 'region', { name: 'Server status' } );
		expect(
			within( rail ).getByText(
				/JetEngine's own MCP server is switched on/
			)
		).toBeInTheDocument();
	} );

	it( 'says nothing about JetEngine when its MCP server is off', () => {
		window.history.replaceState(
			{},
			'',
			'/wp-admin/admin.php?page=emcp-tools-connection'
		);
		render(
			<AppProviders>
				<ConnectionScreen data={ data } />
			</AppProviders>
		);
		expect(
			screen.queryByText( /JetEngine's own MCP server/ )
		).not.toBeInTheDocument();
	} );
} );
