import { render, screen } from '@testing-library/react-native';
import { act } from 'react';
import { PAYMENT_STATUSES } from '@paydesk/shared';
import i18n, { setLocale } from '@/i18n';
import { StatusPill } from './StatusPill';

afterEach(() => act(() => setLocale('en')));

describe('StatusPill', () => {
  it.each(PAYMENT_STATUSES)('labels %s with text, not colour alone', async (status) => {
    await render(<StatusPill status={status} />);
    expect(screen.getByText(i18n.t(`status.payment.${status}`))).toBeOnTheScreen();
  });

  it('follows the language', async () => {
    await render(<StatusPill status="success" />);
    expect(screen.getByText('Paid')).toBeOnTheScreen();
    await act(() => setLocale('sw'));
    expect(screen.queryByText('Paid')).toBeNull();
    expect(screen.getByText(i18n.t('status.payment.success', { lng: 'sw' }))).toBeOnTheScreen();
  });
});
