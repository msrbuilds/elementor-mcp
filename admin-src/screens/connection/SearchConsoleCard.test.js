import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import apiFetch from '@wordpress/api-fetch';
import { AppProviders } from '@emcp/ui';
import { NOTICE, SearchConsoleCard } from './SearchConsoleCard';

jest.mock( '@wordpress/api-fetch', () => jest.fn() );

const base = {
	client_saved: false,
	connected: false,
	problem: '',
	client_problem: false,
	property: '',
	connected_at: 0,
	testing_mode: false,
	expires_at: 0,
	redirect_uri:
		'https://ex.test/wp-admin/admin-post.php?action=emcp_tools_gsc_callback',
	supported: true,
	licensed: true,
	tool_enabled: true,
	tools_url: '/wp-admin/admin.php?page=emcp-tools-tools',
};
const ready = { client_saved: true };
const connected = {
	client_saved: true,
	connected: true,
	connected_at: 1766361600,
	property: 'sc-domain:ex.test',
};

function mount( state = {}, navigate = jest.fn() ) {
	render(
		<AppProviders>
			<SearchConsoleCard
				initial={ { ...base, ...state } }
				navigate={ navigate }
			/>
		</AppProviders>
	);
	return navigate;
}

const called = ( path, method = 'GET' ) =>
	apiFetch.mock.calls.find(
		( [ o ] ) => o.path.endsWith( path ) && ( o.method || 'GET' ) === method
	);

beforeEach( () => apiFetch.mockReset() );

describe( 'SearchConsoleCard', () => {
	it( 'explains the setup, saves the client and keeps no secret in the field', async () => {
		apiFetch.mockResolvedValue( { ...base, ...ready } );
		mount();
		expect( screen.getByText( base.redirect_uri ) ).toBeVisible();
		await userEvent.type( screen.getByLabelText( 'Client ID' ), 'my-id' );
		await userEvent.type(
			screen.getByLabelText( 'Client secret' ),
			'my-secret'
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Save client' } )
		);
		expect( called( '/search-console/client', 'POST' )[ 0 ].data ).toEqual(
			{ client_id: 'my-id', client_secret: 'my-secret' }
		);
		await userEvent.click(
			await screen.findByRole( 'button', { name: 'Change client' } )
		);
		expect( screen.getByLabelText( 'Client secret' ) ).toHaveValue( '' );
	} );

	it( 'shows the server message when the client is refused', async () => {
		apiFetch.mockRejectedValue( {
			code: 'invalid_client_id',
			message: 'This is not a Google client ID.',
		} );
		mount();
		await userEvent.type( screen.getByLabelText( 'Client ID' ), 'x' );
		await userEvent.type( screen.getByLabelText( 'Client secret' ), 'y' );
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Save client' } )
		);
		expect(
			( await screen.findAllByText( 'This is not a Google client ID.' ) )
				.length
		).toBeGreaterThan( 0 );
	} );

	it( 'says where the data goes before it opens Google', async () => {
		apiFetch.mockResolvedValue( {
			...base,
			...ready,
			url: 'https://accounts.google.com/o',
		} );
		const navigate = mount( ready );
		expect( screen.getByText( NOTICE() ) ).toBeVisible();
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Connect Google account' } )
		);
		expect( navigate ).toHaveBeenCalledWith(
			'https://accounts.google.com/o'
		);
	} );

	it( 'asks for a property after the sign-in, with the best match chosen', async () => {
		const state = { ...base, ...connected, property: '' };
		apiFetch.mockImplementation( ( { path } ) =>
			Promise.resolve(
				path.endsWith( '/properties' )
					? {
							...state,
							properties: [
								{
									id: 'https://a.test/',
									type: 'url_prefix',
									permission: 'full',
								},
								{
									id: 'sc-domain:ex.test',
									type: 'domain',
									permission: 'owner',
								},
							],
							suggested: 'sc-domain:ex.test',
						}
					: { ...state, property: 'sc-domain:ex.test' }
			)
		);
		mount( { ...connected, property: '' } );
		expect( await screen.findByLabelText( 'Property' ) ).toHaveValue(
			'sc-domain:ex.test'
		);
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Use this property' } )
		);
		expect(
			called( '/search-console/property', 'POST' )[ 0 ].data
		).toEqual( { property: 'sc-domain:ex.test' } );
		expect( await screen.findByText( 'Connected' ) ).toBeVisible();
	} );

	it( 'says so when the account has no property', async () => {
		apiFetch.mockResolvedValue( {
			...base,
			...connected,
			property: '',
			properties: [],
			suggested: '',
		} );
		mount( { ...connected, property: '' } );
		expect(
			await screen.findByText( /has no website in Search Console/ )
		).toBeVisible();
	} );

	it( 'disconnects only after a question', async () => {
		apiFetch.mockResolvedValue( { ...base, revoked: false } );
		mount( connected );
		expect( screen.getByText( 'ex.test (domain)' ) ).toBeVisible();
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Disconnect' } )
		);
		expect( apiFetch ).not.toHaveBeenCalled();
		await userEvent.click(
			within( screen.getByRole( 'dialog' ) ).getByRole( 'button', {
				name: 'Disconnect',
			} )
		);
		const [ sent ] = called( '/search-console', 'DELETE' );
		expect( sent.data ).toEqual( { confirm: true, revoke: false } );
		expect( await screen.findByLabelText( 'Client ID' ) ).toBeVisible();
	} );

	it( 'names the tool switch when the tool is off', () => {
		mount( { ...connected, tool_enabled: false } );
		expect(
			screen.getByRole( 'link', { name: 'Open Tools' } )
		).toHaveAttribute( 'href', base.tools_url );
	} );

	it( 'asks to connect again when Google refused the sign-in', async () => {
		mount( { ...connected, problem: 'reconnect_required' } );
		expect( screen.getByText( 'Reconnect needed' ) ).toBeVisible();
		expect(
			screen.getByRole( 'button', { name: 'Connect again' } )
		).toBeVisible();
	} );

	it( 'asks for new client details when the saved ones cannot work', () => {
		mount( {
			...connected,
			problem: 'reconnect_required',
			client_problem: true,
		} );
		expect( screen.getByLabelText( 'Client secret' ) ).toBeVisible();
		expect(
			screen.queryByRole( 'button', { name: 'Connect again' } )
		).toBeNull();
		expect(
			screen.getByRole( 'button', { name: 'Disconnect' } )
		).toBeVisible();
	} );

	it( 'offers to change the client beside connecting again', async () => {
		mount( { ...connected, problem: 'reconnect_required' } );
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Change client' } )
		);
		expect( screen.getByLabelText( 'Client ID' ) ).toBeVisible();
	} );

	it( 'notices a dead sign-in while the properties load', async () => {
		apiFetch.mockImplementation( ( { path } ) =>
			path.endsWith( '/properties' )
				? Promise.reject( {
						code: 'reconnect_required',
						message: 'Connect again.',
					} )
				: Promise.resolve( {
						...base,
						...connected,
						problem: 'reconnect_required',
					} )
		);
		mount( { ...connected, property: '' } );
		expect(
			await screen.findByRole( 'button', { name: 'Connect again' } )
		).toBeVisible();
	} );

	it( 'shows the return address of a copied site', () => {
		mount( { ...connected, problem: 'site_copied' } );
		expect( screen.getByText( /copy of the site/ ) ).toBeVisible();
		expect( screen.getByText( base.redirect_uri ) ).toBeVisible();
	} );

	it( 'warns about Testing mode with the day it ends', () => {
		mount( {
			...connected,
			testing_mode: true,
			expires_at: Date.UTC( 2026, 11, 29, 12 ) / 1000,
		} );
		expect( screen.getByText( /Testing mode/ ) ).toHaveTextContent( /29/ );
	} );

	it( 'lets a person without a licence remove the sign-in, nothing else', () => {
		mount( { ...connected, licensed: false } );
		expect(
			screen.getByRole( 'button', { name: 'Disconnect' } )
		).toBeVisible();
		expect( screen.queryByRole( 'button', { name: 'Change' } ) ).toBeNull();
	} );

	it( 'is not offered on a network', () => {
		mount( { supported: false } );
		expect( screen.getByText( /WordPress network/ ) ).toBeVisible();
		expect( screen.queryByLabelText( 'Client ID' ) ).toBeNull();
	} );
} );
