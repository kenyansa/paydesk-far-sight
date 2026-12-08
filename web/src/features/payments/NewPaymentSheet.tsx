import { zodResolver } from '@hookform/resolvers/zod';
import { useRef, useState } from 'react';
import { useForm } from 'react-hook-form';
import { useTranslation } from 'react-i18next';
import { z } from 'zod';
import { createPaymentSchema } from '@paydesk/shared';
import { newIdempotencyKey } from '@/api/client';
import { useCreatePayment } from '@/api/payments';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from '@/components/ui/sheet';
import { Textarea } from '@/components/ui/textarea';
import { errorMessage } from '@/lib/errors';
import { applyApiErrors } from '@/lib/forms';
import { LivePaymentStatus } from './LivePaymentStatus';

type FormInput = z.input<typeof createPaymentSchema>;
type FormOutput = z.output<typeof createPaymentSchema>;

const EMPTY: FormInput = { amount: '', payer_phone: '254', reference: '', description: '' };
const FIELDS = ['amount', 'payer_phone', 'reference', 'description'] as const;

/**
 * New payment drawer (spec 6.2): amount, payer phone, reference, description,
 * then a live status panel.
 *
 * One Idempotency-Key per request body: re-sending the same details (say,
 * after a network error) reuses it, so a double click or a retry never makes
 * a second payment; editing any field makes a new key.
 */
export function NewPaymentSheet({
  open,
  onOpenChange,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
}) {
  const { t } = useTranslation();
  const create = useCreatePayment();
  const [paymentId, setPaymentId] = useState<number | null>(null);
  const keyRef = useRef(newIdempotencyKey());

  const form = useForm<FormInput, unknown, FormOutput>({
    resolver: zodResolver(createPaymentSchema),
    defaultValues: EMPTY,
  });

  function startOver(values: FormInput = EMPTY) {
    setPaymentId(null);
    create.reset();
    form.reset(values);
    keyRef.current = newIdempotencyKey();
  }

  async function send(input: FormOutput) {
    try {
      const { data } = await create.mutateAsync({
        input: { ...input, description: input.description || undefined },
        idempotencyKey: keyRef.current,
      });
      setPaymentId(data.id);
    } catch (error) {
      applyApiErrors(error, form.setError, FIELDS);
    }
  }

  const { errors } = form.formState;

  return (
    <Sheet
      open={open}
      onOpenChange={(next) => {
        onOpenChange(next);
        if (!next) startOver();
      }}
    >
      <SheetContent className="w-full overflow-y-auto sm:max-w-md">
        <SheetHeader>
          <SheetTitle>{t('payments.newTitle')}</SheetTitle>
          <SheetDescription>{t('payments.newDescription')}</SheetDescription>
        </SheetHeader>

        <div className="px-4 pb-6">
          {paymentId === null ? (
            <form
              noValidate
              onSubmit={(e) => void form.handleSubmit(send)(e)}
              // Any edit changes the request body, so it gets a new Idempotency-Key.
              onChange={() => {
                keyRef.current = newIdempotencyKey();
              }}
            >
              <FieldGroup>
                {create.error && !Object.keys(errors).length && (
                  <Alert variant="destructive">
                    <AlertDescription>{errorMessage(create.error, t)}</AlertDescription>
                  </Alert>
                )}
                <Field data-invalid={errors.amount ? true : undefined}>
                  <FieldLabel htmlFor="amount">{t('payments.amount')}</FieldLabel>
                  <Input
                    aria-invalid={errors.amount ? true : undefined}
                    id="amount"
                    inputMode="numeric"
                    autoFocus
                    className="tabular-nums"
                    {...form.register('amount')}
                  />
                  <FieldError errors={[errors.amount]} />
                </Field>
                <Field data-invalid={errors.payer_phone ? true : undefined}>
                  <FieldLabel htmlFor="payer_phone">{t('payments.payerPhone')}</FieldLabel>
                  <Input
                    aria-invalid={errors.payer_phone ? true : undefined}
                    id="payer_phone"
                    inputMode="numeric"
                    autoComplete="tel"
                    className="tabular-nums"
                    {...form.register('payer_phone')}
                  />
                  <FieldDescription>{t('auth.phoneHint')}</FieldDescription>
                  <FieldError errors={[errors.payer_phone]} />
                </Field>
                <Field data-invalid={errors.reference ? true : undefined}>
                  <FieldLabel htmlFor="reference">{t('payments.reference')}</FieldLabel>
                  <Input
                    aria-invalid={errors.reference ? true : undefined}
                    id="reference"
                    {...form.register('reference')}
                  />
                  <FieldDescription>{t('payments.referenceHint')}</FieldDescription>
                  <FieldError errors={[errors.reference]} />
                </Field>
                <Field data-invalid={errors.description ? true : undefined}>
                  <FieldLabel htmlFor="description">{t('payments.description')}</FieldLabel>
                  <Textarea
                    aria-invalid={errors.description ? true : undefined}
                    id="description"
                    rows={2}
                    {...form.register('description')}
                  />
                  <FieldError errors={[errors.description]} />
                </Field>
                <Button type="submit" size="lg" disabled={create.isPending}>
                  {create.isPending ? t('payments.sending') : t('payments.send')}
                </Button>
              </FieldGroup>
            </form>
          ) : (
            <LivePaymentStatus
              paymentId={paymentId}
              onRetried={(payment) => setPaymentId(payment.id)}
              onNew={() => startOver()}
            />
          )}
        </div>
      </SheetContent>
    </Sheet>
  );
}
