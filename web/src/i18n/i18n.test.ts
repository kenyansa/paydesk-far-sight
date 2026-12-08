import en from '@paydesk/shared/i18n/en.json';
import sw from '@paydesk/shared/i18n/sw.json';
import { createPaymentSchema, reconciliationRunSchema } from '@paydesk/shared';
import i18n, { setLocale } from '@/i18n';

type Tree = { [key: string]: string | Tree };

/** Flatten nested strings to "a.b.c" → value. */
function flatten(tree: Tree, prefix = ''): Record<string, string> {
  return Object.entries(tree).reduce<Record<string, string>>((out, [key, value]) => {
    const path = prefix ? `${prefix}.${key}` : key;
    return typeof value === 'string'
      ? { ...out, [path]: value }
      : { ...out, ...flatten(value, path) };
  }, {});
}

const placeholders = (s: string) => [...s.matchAll(/\{\{(\w+)\}\}/g)].map((m) => m[1]).sort();

describe('translations', () => {
  const enKeys = flatten(en as Tree);
  const swKeys = flatten(sw as Tree);

  it('Kiswahili has every English key and no extras', () => {
    expect(Object.keys(swKeys).sort()).toEqual(Object.keys(enKeys).sort());
  });

  it('no Kiswahili string is empty, and placeholders match', () => {
    for (const [key, value] of Object.entries(enKeys)) {
      expect({ key, empty: swKeys[key]?.trim() === '' }).toEqual({ key, empty: false });
      expect({ key, vars: placeholders(swKeys[key] ?? '') }).toEqual({
        key,
        vars: placeholders(value),
      });
    }
  });
});

describe('validation messages follow the language', () => {
  afterEach(() => setLocale('en'));

  /** First message for a field, as FieldError would show it. */
  function messageFor(
    result: { success: boolean; error?: { issues: { path: PropertyKey[]; message: string }[] } },
    field: string,
  ) {
    const raw = result.error?.issues.find((i) => i.path[0] === field)?.message ?? '';
    return i18n.exists(raw) ? i18n.t(raw) : raw;
  }

  it('translates custom and built-in messages', () => {
    const bad = { amount: '10.5', payer_phone: '0712', reference: '' };
    let result = createPaymentSchema.safeParse(bad);
    expect(messageFor(result, 'amount')).toBe('Whole shillings only.');
    expect(messageFor(result, 'payer_phone')).toBe('Use the format 2547XXXXXXXX.');
    expect(messageFor(result, 'reference')).toBe('This field is required.');

    setLocale('sw');
    result = createPaymentSchema.safeParse(bad);
    expect(messageFor(result, 'amount')).toBe('Shilingi kamili tu.');
    expect(messageFor(result, 'payer_phone')).toBe('Tumia muundo 2547XXXXXXXX.');
    expect(messageFor(result, 'reference')).toBe('Sehemu hii inahitajika.');
    expect(messageFor(createPaymentSchema.safeParse({ ...bad, amount: '300000' }), 'amount')).toBe(
      'Usizidi 250,000.',
    );
    expect(
      messageFor(reconciliationRunSchema.safeParse({ from: '2026-12-05', to: '2026-12-01' }), 'to'),
    ).toBe('Tarehe ya mwisho iwe sawa au baada ya tarehe ya kuanza.');
  });

  it('sets <html lang> for screen readers and the API', () => {
    setLocale('sw');
    expect(document.documentElement.lang).toBe('sw');
  });
});
