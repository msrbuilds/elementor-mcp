import { act, fireEvent, render, screen } from '@testing-library/react';
import { axe } from 'jest-axe';
import { copyText, CopyButton, CopyField, CodeBlock } from './Code';

const browserProperties = [
	[ window, 'isSecureContext' ],
	[ navigator, 'clipboard' ],
	[ document, 'execCommand' ],
].map( ( [ target, key ] ) => [
	target,
	key,
	Object.getOwnPropertyDescriptor( target, key ),
] );

afterEach( () => {
	for ( const [ target, key, descriptor ] of browserProperties ) {
		if ( descriptor ) {
			Object.defineProperty( target, key, descriptor );
		} else {
			delete target[ key ];
		}
	}
} );

function setSecure( secure, clipboard ) {
	Object.defineProperty( window, 'isSecureContext', {
		value: secure,
		configurable: true,
	} );
	Object.defineProperty( navigator, 'clipboard', {
		value: clipboard,
		configurable: true,
	} );
}

describe( 'copyText', () => {
	it( 'uses the Clipboard API in a secure context', async () => {
		const writeText = jest.fn().mockResolvedValue();
		setSecure( true, { writeText } );
		await expect( copyText( 'abc' ) ).resolves.toBe( true );
		expect( writeText ).toHaveBeenCalledWith( 'abc' );
	} );

	it( 'falls back to execCommand on plain http', async () => {
		setSecure( false, undefined );
		document.execCommand = jest.fn().mockReturnValue( true );
		await expect( copyText( 'abc' ) ).resolves.toBe( true );
		expect( document.execCommand ).toHaveBeenCalledWith( 'copy' );
		expect( document.querySelector( 'textarea' ) ).toBeNull();
	} );

	it( 'reports failure honestly', async () => {
		setSecure( false, undefined );
		document.execCommand = jest.fn().mockReturnValue( false );
		await expect( copyText( 'abc' ) ).resolves.toBe( false );
	} );
} );

describe( 'CopyButton', () => {
	beforeEach( () => jest.useFakeTimers() );
	afterEach( () => jest.useRealTimers() );

	it( 'shows Copied for 2 seconds', async () => {
		const writeText = jest.fn().mockResolvedValue();
		setSecure( true, { writeText } );
		render( <CopyButton text="x" label="Copy" /> );
		// Flush the async clipboard result before starting the two-second check.
		await act( async () => {
			fireEvent.click( screen.getByRole( 'button', { name: 'Copy' } ) );
		} );
		expect( writeText ).toHaveBeenCalledWith( 'x' );
		expect( screen.getByRole( 'button' ) ).toHaveTextContent( 'Copied' );
		act( () => jest.advanceTimersByTime( 1999 ) );
		expect( screen.getByRole( 'button' ) ).toHaveTextContent( 'Copied' );
		act( () => jest.advanceTimersByTime( 1 ) );
		expect( screen.getByRole( 'button' ) ).toHaveTextContent( 'Copy' );
	} );

	it( 'shows Copy failed when nothing could copy', async () => {
		setSecure( false, undefined );
		document.execCommand = jest.fn().mockReturnValue( false );
		render( <CopyButton text="x" label="Copy" /> );
		await act( async () => {
			fireEvent.click( screen.getByRole( 'button', { name: 'Copy' } ) );
		} );
		expect( screen.getByRole( 'button' ) ).toHaveTextContent(
			'Copy failed'
		);
	} );
} );

describe( 'CopyField and CodeBlock', () => {
	it( 'makes the scrollable value reachable by keyboard', () => {
		const { container } = render(
			<>
				<CopyField label="URL" value="https://example.test" />
				<CodeBlock label="Config" value="{}" />
			</>
		);
		expect(
			container.querySelector( '.eui-copy-field__value' )
		).toHaveAttribute( 'tabindex', '0' );
		expect( container.querySelector( '.eui-code__pre' ) ).toHaveAttribute(
			'tabindex',
			'0'
		);
	} );

	it( 'render values as text, never HTML', async () => {
		const { container } = render(
			<>
				<CopyField
					label="Server URL"
					value="https://msrplugins.test/wp-json/mcp/emcp-tools-server"
				/>
				<CodeBlock
					label="Snippet code"
					value={ '<?php echo "<b>x</b>";' }
				/>
			</>
		);
		expect( container.querySelector( 'b' ) ).toBeNull();
		expect( screen.getByText( /echo "<b>x<\/b>"/ ) ).toBeInTheDocument();
		expect( await axe( container ) ).toHaveNoViolations();
	} );
} );
