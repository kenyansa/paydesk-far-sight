import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { ReasonDialog } from './ReasonDialog';

describe('ReasonDialog', () => {
  it('asks for a reason in plain words, clears the error on typing, and trims what it sends', async () => {
    const onConfirm = jest.fn();
    render(
      <ReasonDialog
        open
        onOpenChange={() => {}}
        title="Reverse INV-1"
        description="This cannot be undone."
        confirmLabel="Reverse payment"
        pending={false}
        onConfirm={onConfirm}
      />,
    );
    const user = userEvent.setup();

    await user.click(screen.getByRole('button', { name: 'Reverse payment' }));
    expect(screen.getByText('Please write a short explanation.')).toBeInTheDocument();
    expect(onConfirm).not.toHaveBeenCalled();

    await user.type(screen.getByLabelText('Reason'), '  Charged twice ');
    expect(screen.queryByText('Please write a short explanation.')).not.toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Reverse payment' }));
    expect(onConfirm).toHaveBeenCalledWith('Charged twice');
  });
});
