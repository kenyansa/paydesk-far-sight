import { zodResolver } from '@hookform/resolvers/zod';
import { CheckIcon } from 'lucide-react';
import { useState } from 'react';
import { useForm, type Path, type Resolver } from 'react-hook-form';
import { Link, useNavigate, useSearchParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { z } from 'zod';
import {
  accountSchema,
  governmentEntitySchema,
  privateBusinessSchema,
  type MerchantType,
  type RegisterInput,
} from '@paydesk/shared';
import { useRegister } from '@/api/auth';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { errorMessage } from '@/lib/errors';
import { applyApiErrors } from '@/lib/forms';
import { cn } from '@/lib/utils';
import { pendingChallenge } from './pendingChallenge';

/** Who is registering: a merchant of either type, or a payer (account step only). */
type RegisterType = MerchantType | 'payer';

/** All fields of both steps; step 2 fields depend on the merchant type. */
type FormValues = z.input<typeof accountSchema> & {
  business_name: string;
  registration_no?: string;
  kra_pin?: string;
  entity_code?: string;
  department?: string;
};
type FormContext = { step: 1 | 2; type: RegisterType };

/** Each step validates only its own fields, against the shared schemas. */
const resolver: Resolver<FormValues, FormContext> = (values, context, options) => {
  const schema =
    context?.step === 2
      ? (context.type === 'government' ? governmentEntitySchema : privateBusinessSchema).loose()
      : accountSchema.loose();
  return (zodResolver(schema) as unknown as Resolver<FormValues, FormContext>)(
    values,
    context,
    options,
  );
};

const ACCOUNT_FIELDS = ['name', 'email', 'phone', 'password'] as const;
const BUSINESS_FIELDS: Record<RegisterType, readonly Path<FormValues>[]> = {
  private: ['business_name', 'registration_no', 'kra_pin'],
  government: ['business_name', 'entity_code', 'department'],
  payer: [],
};

/**
 * Register: stepper Account → Business details (spec 6.2). Fields switch by
 * merchant type (?type=private|government). A payer (?type=payer) fills in the
 * account step only. On success the user goes to email verification with the
 * challenge the API returned.
 */
export default function RegisterPage() {
  const { t, i18n } = useTranslation();
  const navigate = useNavigate();
  const [params] = useSearchParams();
  const requested = params.get('type');
  const type: RegisterType =
    requested === 'government' || requested === 'payer' ? requested : 'private';
  const isPayer = type === 'payer';
  const [step, setStep] = useState<1 | 2>(1);
  const register = useRegister();

  const form = useForm<FormValues, FormContext>({
    defaultValues: { name: '', email: '', phone: '254', password: '', business_name: '' },
    resolver,
    context: { step, type },
  });
  const { errors } = form.formState;

  const next = form.handleSubmit(() => setStep(2));

  const submit = form.handleSubmit(async (values) => {
    const account = accountSchema.parse(values);
    const locale = i18n.resolvedLanguage === 'sw' ? 'sw' : 'en';
    const input: RegisterInput =
      type === 'payer'
        ? { type: 'payer', ...account, locale }
        : type === 'private'
          ? { type: 'private', ...account, ...privateBusinessSchema.parse(values), locale }
          : { type: 'government', ...account, ...governmentEntitySchema.parse(values), locale };

    try {
      const result = await register.mutateAsync(input);
      pendingChallenge.save({ challenge: result.challenge, email: account.email });
      navigate('/verify-email', { state: { challenge: result.challenge, email: account.email } });
    } catch (error) {
      // Send the user back to whichever step holds the first server-side error.
      applyApiErrors(error, form.setError, [...ACCOUNT_FIELDS, ...BUSINESS_FIELDS[type]]);
      if (ACCOUNT_FIELDS.some((f) => form.getFieldState(f).error)) setStep(1);
    }
  });

  function field(
    name: Path<FormValues>,
    label: string,
    props: React.ComponentProps<typeof Input> = {},
    hint?: string,
  ) {
    const error = form.getFieldState(name, form.formState).error;
    return (
      <Field data-invalid={error ? true : undefined}>
        <FieldLabel htmlFor={name}>{label}</FieldLabel>
        <Input
          id={name}
          aria-invalid={error ? true : undefined}
          {...props}
          {...form.register(name)}
        />
        {hint && <FieldDescription>{hint}</FieldDescription>}
        <FieldError errors={[error]} />
      </Field>
    );
  }

  const steps = [t('auth.register.stepAccount'), t('auth.register.stepBusiness')];

  return (
    <Card className="mx-auto w-full max-w-lg">
      <CardHeader>
        <CardTitle role="heading" aria-level={1} className="text-xl">
          {t('auth.register.title')}
        </CardTitle>
        <CardDescription>
          {isPayer ? t('auth.register.payerDescription') : t(`merchantType.${type}`)}
        </CardDescription>
        {!isPayer && (
          <ol
            className="mt-4 flex items-center gap-2"
            aria-label={t('auth.register.stepOf', { step, total: 2 })}
          >
            {steps.map((label, i) => {
              const n = i + 1;
              const done = step > n;
              return (
                <li
                  key={label}
                  className="flex flex-1 items-center gap-2"
                  aria-current={step === n ? 'step' : undefined}
                >
                  <span
                    className={cn(
                      'flex size-6 shrink-0 items-center justify-center rounded-full border text-xs font-semibold',
                      step >= n
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'text-muted-foreground',
                    )}
                  >
                    {done ? <CheckIcon className="size-3.5" aria-hidden="true" /> : n}
                  </span>
                  <span
                    className={cn('text-sm', step === n ? 'font-medium' : 'text-muted-foreground')}
                  >
                    {label}
                  </span>
                  {n < steps.length && (
                    <span className="h-px flex-1 bg-border" aria-hidden="true" />
                  )}
                </li>
              );
            })}
          </ol>
        )}
      </CardHeader>
      <CardContent>
        <form noValidate onSubmit={(e) => void (step === 1 && !isPayer ? next(e) : submit(e))}>
          <FieldGroup>
            {register.error && !Object.keys(errors).length && (
              <Alert variant="destructive">
                <AlertDescription>{errorMessage(register.error, t)}</AlertDescription>
              </Alert>
            )}

            {step === 1 ? (
              <>
                {field(
                  'name',
                  type === 'government' ? t('auth.register.officerName') : t('auth.name'),
                  {
                    autoComplete: 'name',
                    autoFocus: true,
                  },
                )}
                {field('email', t('auth.email'), { type: 'email', autoComplete: 'email' })}
                {field(
                  'phone',
                  t('auth.phone'),
                  { inputMode: 'numeric', autoComplete: 'tel' },
                  t('auth.phoneHint'),
                )}
                {field(
                  'password',
                  t('auth.password'),
                  { type: 'password', autoComplete: 'new-password' },
                  t('auth.passwordHint'),
                )}
                {isPayer ? (
                  <Button type="submit" disabled={register.isPending}>
                    {register.isPending ? t('auth.register.submitting') : t('auth.register.submit')}
                  </Button>
                ) : (
                  <Button type="submit">{t('common.next')}</Button>
                )}
              </>
            ) : (
              <>
                {field(
                  'business_name',
                  type === 'government'
                    ? t('auth.register.entityName')
                    : t('auth.register.businessName'),
                  { autoFocus: true },
                )}
                {type === 'private' ? (
                  <>
                    {field('registration_no', t('auth.register.registrationNo'))}
                    {field(
                      'kra_pin',
                      t('auth.register.kraPin'),
                      { autoCapitalize: 'characters' },
                      t('auth.register.kraPinHint'),
                    )}
                  </>
                ) : (
                  <>
                    {field('entity_code', t('auth.register.entityCode'))}
                    {field('department', t('auth.register.department'))}
                  </>
                )}
                <div className="flex gap-2">
                  <Button type="button" variant="outline" onClick={() => setStep(1)}>
                    {t('common.back')}
                  </Button>
                  <Button type="submit" className="flex-1" disabled={register.isPending}>
                    {register.isPending ? t('auth.register.submitting') : t('auth.register.submit')}
                  </Button>
                </div>
              </>
            )}

            <p className="text-center text-sm text-muted-foreground">
              {t('auth.register.haveAccount')}{' '}
              <Link
                to="/login"
                className="font-medium text-primary underline-offset-4 hover:underline"
              >
                {t('landing.logIn')}
              </Link>
            </p>
          </FieldGroup>
        </form>
      </CardContent>
    </Card>
  );
}
