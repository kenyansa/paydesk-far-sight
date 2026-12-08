import { act, render, screen } from '@testing-library/react';
import { setLocale } from '@/i18n';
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

describe('StatusPill labels', () => {
  afterEach(() => setLocale('en'));

  it('covers reconciliation runs and follows the language', async () => {
    const { rerender } = render(<StatusPill kind="reconciliation" status="completed" />);
    expect(screen.getByText('Completed')).toBeInTheDocument();
    // changeLanguage settles asynchronously: let React apply it inside act.
    await act(async () => setLocale('sw'));
    rerender(<StatusPill kind="payment" status="success" />);
    expect(screen.getByText('Imelipwa')).toBeInTheDocument();
    rerender(<StatusPill kind="merchant" status="under_review" />);
    expect(screen.getByText('Inakaguliwa')).toBeInTheDocument();
  });
});
