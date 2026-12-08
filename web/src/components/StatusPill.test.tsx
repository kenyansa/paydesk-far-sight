import { render, screen } from '@testing-library/react';
import { StatusPill } from './StatusPill';

describe('StatusPill', () => {
  it('shows a translated label with an icon, not colour alone', () => {
    const { container } = render(<StatusPill kind="payment" status="success" />);
    expect(screen.getByText('Paid')).toBeInTheDocument();
    expect(container.querySelector('svg')).not.toBeNull();
    expect(container.firstChild).toHaveAttribute('data-tone', 'success');
  });

  it('maps statuses to tones', () => {
    const { container, rerender } = render(<StatusPill kind="payment" status="pending" />);
    expect(container.firstChild).toHaveAttribute('data-tone', 'pending');
    rerender(<StatusPill kind="merchant" status="rejected" />);
    expect(container.firstChild).toHaveAttribute('data-tone', 'danger');
    rerender(<StatusPill kind="kyc" status="approved" />);
    expect(container.firstChild).toHaveAttribute('data-tone', 'success');
  });
});
