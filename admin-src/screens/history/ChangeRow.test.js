import { render, screen } from '@testing-library/react';
import { ChangeRow } from './ChangeRow';

const base = {
	id: 'a1',
	type: 'edit',
	title: 'Amelia: notification x (email) (update-notification)',
	description: 'amelia notification 11',
	tool: 'update-notification',
	time: 1700000000,
	rolledBack: false,
	diffable: false,
	reversible: true,
	reason: '',
};

describe( 'ChangeRow details', () => {
	it( 'shows the details a filter adds', () => {
		render(
			<ul>
				<ChangeRow
					row={ {
						...base,
						details: [
							{
								label: 'Successful receipts created since this edit',
								value: 2,
							},
						],
					} }
					busy={ false }
					onUndo={ () => {} }
					onDiff={ () => {} }
					onDelete={ () => {} }
				/>
			</ul>
		);
		expect(
			screen.getByText( 'Successful receipts created since this edit: 2' )
		).toBeInTheDocument();
	} );

	it( 'shows nothing extra without details', () => {
		render(
			<ul>
				<ChangeRow
					row={ base }
					busy={ false }
					onUndo={ () => {} }
					onDiff={ () => {} }
					onDelete={ () => {} }
				/>
			</ul>
		);
		expect( screen.queryByText( /receipts/ ) ).toBeNull();
	} );
} );
