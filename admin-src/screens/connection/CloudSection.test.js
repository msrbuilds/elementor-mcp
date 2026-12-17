import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { AppProviders } from '@emcp/ui';
import { CloudSection } from './CloudSection';

const base = {
	connected: true,
	healthy: true,
	baseUrl: 'https://emcptools.com',
	account: 'mi•••@gmail.com',
	host: 'emcptools.com',
	connectedAt: '2026-09-20',
	gateway: false,
	connectAction: 'emcp_tools_cloud_connect',
	connectNonce: 'cn',
	disconnectUrl: '/d',
	reissueUrl: '/r',
	gatewayOffUrl: '/off',
	sync: null,
};

function mount( cloud = {}, navigate = jest.fn() ) {
	render(
		<AppProviders>
			<CloudSection
				data={ {
					adminPostUrl: '/wp-admin/admin-post.php',
					cloud: { ...base, ...cloud },
				} }
				navigate={ navigate }
			/>
		</AppProviders>
	);
	return navigate;
}

describe( 'CloudSection account card', () => {
	it( 'distinguishes the management actor from existing execution credentials', () => {
		render(
			<AppProviders>
				<CloudSection
					data={ {
						adminPostUrl: '/wp-admin/admin-post.php',
						cloud: base,
						management: {
							id: 42,
							login: 'site-manager',
							url: '/wp-admin/admin.php?page=emcp-tools-management',
						},
					} }
				/>
			</AppProviders>
		);
		expect(
			screen.getByText(
				'Managing this site as site-manager (WordPress user ID 42).'
			)
		).toBeVisible();
		expect(
			screen.getByText(
				/Existing MCP credentials retain their original execution identity/
			)
		).toBeVisible();
		expect(
			screen.getByRole( 'link', { name: 'Manage local access' } )
		).toHaveAttribute(
			'href',
			'/wp-admin/admin.php?page=emcp-tools-management'
		);
	} );
	it( 'blocks copied credentials and confirms separate site identity', async () => {
		mount( {
			connected: false,
			identityConflict: true,
			separateAction: 'emcp_tools_cloud_separate',
			separateNonce: 'separate-nonce',
		} );
		expect(
			screen.queryByRole( 'button', { name: 'Connect to EMCP Cloud' } )
		).toBeNull();
		const button = screen.getByRole( 'button', {
			name: 'Connect as a separate site',
		} );
		const form = button.closest( 'form' );
		expect(
			form.querySelector( 'input[name="confirm_separate"]' ).value
		).toBe( '1' );
		expect( form.querySelector( 'input[name="_wpnonce"]' ).value ).toBe(
			'separate-nonce'
		);
		await userEvent.click( button );
		const dialog = await screen.findByRole( 'dialog', {
			name: 'Give this installation a separate Cloud identity?',
		} );
		// Ticket 210: the dialog had no text at all.
		expect( dialog ).toHaveTextContent( /original site stays connected/i );
		expect( dialog ).toHaveTextContent( /Connect to EMCP Cloud/ );
		await userEvent.click(
			within( dialog ).getByRole( 'button', { name: 'Cancel' } )
		);
		expect( screen.queryByRole( 'dialog' ) ).toBeNull();
	} );

	it( 'explains what pulling settings overwrites', async () => {
		mount( { sync: { entitled: true, nonce: 'n', billingUrl: '#' } } );
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Pull settings from cloud' } )
		);
		expect( await screen.findByRole( 'dialog' ) ).toHaveTextContent(
			/tool toggles/
		);
	} );
	it( 'names the linked account, redacted, with the host and date', () => {
		mount();
		expect( screen.getByText( 'mi•••@gmail.com' ) ).toBeInTheDocument();
		const when = new Date( '2026-09-20T00:00:00Z' ).toLocaleDateString(
			undefined,
			{ dateStyle: 'medium', timeZone: 'UTC' }
		);
		expect(
			screen.getByText( `emcptools.com · Connected ${ when }` )
		).toBeInTheDocument();
	} );

	it( 'says how to see the email when the connection predates it', () => {
		mount( { account: '', connectedAt: '', gateway: true } );
		expect( screen.getByText( 'EMCP Cloud account' ) ).toBeInTheDocument();
		expect( screen.getByText( 'emcptools.com' ) ).toBeInTheDocument();
		// Reconnecting keeps gateway access as it is.
		const button = screen.getByRole( 'button', {
			name: 'Reconnect to show the account email',
		} );
		const form = button.closest( 'form' );
		expect( form.querySelector( 'input[name="action"]' ).value ).toBe(
			'emcp_tools_cloud_connect'
		);
		expect(
			form.querySelector( 'input[name="emcp_gateway_optin"]' )
		).not.toBeNull();
	} );

	it( 'switching gateway access on provisions it', async () => {
		const navigate = mount();
		const sw = screen.getByRole( 'switch', { name: 'Gateway access' } );
		expect( sw ).toHaveAttribute( 'aria-checked', 'false' );
		expect(
			screen.queryByRole( 'link', { name: 'Re-issue credential' } )
		).toBeNull();
		await userEvent.click( sw );
		expect( navigate ).toHaveBeenCalledWith( '/r' );
		expect( sw ).toHaveAttribute( 'aria-checked', 'true' );
		expect( sw ).toBeDisabled();
	} );

	it( 'switching gateway access off asks first', async () => {
		const navigate = mount( { gateway: true } );
		const sw = screen.getByRole( 'switch', { name: 'Gateway access' } );
		expect( sw ).toHaveAttribute( 'aria-checked', 'true' );
		await userEvent.click( sw );
		const dialog = await screen.findByRole( 'dialog', {
			name: 'Turn off gateway access?',
		} );
		await userEvent.click(
			within( dialog ).getByRole( 'button', { name: 'Cancel' } )
		);
		expect( navigate ).not.toHaveBeenCalled();
		expect( sw ).toHaveAttribute( 'aria-checked', 'true' );

		await userEvent.click( sw );
		await userEvent.click(
			within(
				await screen.findByRole( 'dialog', {
					name: 'Turn off gateway access?',
				} )
			).getByRole( 'button', { name: 'Turn off' } )
		);
		expect( navigate ).toHaveBeenCalledWith( '/off' );
	} );

	it( 'offers a credential re-issue while the gateway is on', () => {
		mount( { gateway: true } );
		expect(
			screen.getByRole( 'link', { name: 'Re-issue credential' } )
		).toHaveAttribute( 'href', '/r' );
	} );

	it( 'disconnect asks first and then leaves', async () => {
		const navigate = mount();
		await userEvent.click(
			screen.getByRole( 'button', { name: 'Disconnect' } )
		);
		await userEvent.click(
			within(
				await screen.findByRole( 'dialog', {
					name: 'Disconnect EMCP Cloud?',
				} )
			).getByRole( 'button', { name: 'Disconnect' } )
		);
		expect( navigate ).toHaveBeenCalledWith( '/d' );
		// Cloud can take a while to answer: show that it is under way.
		expect(
			screen.getByRole( 'button', { name: 'Disconnect' } )
		).toBeDisabled();
	} );

	it( 'connecting uses a gateway switch that is on by default', async () => {
		mount( { connected: false, healthy: false } );
		const sw = screen.getByRole( 'switch', {
			name: 'Let EMCP Cloud manage this site through the gateway',
		} );
		const form = sw.closest( 'form' );
		expect( sw ).toHaveAttribute( 'aria-checked', 'true' );
		expect(
			form.querySelector( 'input[name="emcp_gateway_optin"]' )
		).not.toBeNull();
		await userEvent.click( sw );
		expect(
			form.querySelector( 'input[name="emcp_gateway_optin"]' )
		).toBeNull();
	} );
} );
