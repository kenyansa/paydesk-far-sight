import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { updateMerchantSchema, type Merchant, type UpdateMerchantInput } from '@paydesk/shared';
import { useUpdateMerchant } from '@/api/merchant';
import { Button } from '@/components/ui/button';
import { Card, CardAction, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Field, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { errorMessage } from '@/lib/errors';
import { applyApiErrors } from '@/lib/forms';

type Key = keyof UpdateMerchantInput;

/** Business details, editable before review or after a rejection (PATCH /merchant). */
export function BusinessDetailsCard({
  merchant,
  editable,
}: {
  merchant: Merchant;
  editable: boolean;
}) {
  const { t } = useTranslation();
  const [editing, setEditing] = useState(false);
  const update = useUpdateMerchant();

  const fields: { key: Key; label: string }[] =
    merchant.type === 'private'
      ? [
          { key: 'business_name', label: t('auth.register.businessName') },
          { key: 'registration_no', label: t('auth.register.registrationNo') },
          { key: 'kra_pin', label: t('auth.register.kraPin') },
        ]
      : [
          { key: 'business_name', label: t('auth.register.entityName') },
          { key: 'entity_code', label: t('auth.register.entityCode') },
          { key: 'department', label: t('auth.register.department') },
        ];

  const form = useForm<UpdateMerchantInput>({
    resolver: zodResolver(updateMerchantSchema),
    values: Object.fromEntries(fields.map((f) => [f.key, merchant[f.key] ?? ''])),
  });

  const save = form.handleSubmit(async (values) => {
    try {
      await update.mutateAsync(values);
      toast.success(t('onboarding.detailsSaved'));
      setEditing(false);
    } catch (error) {
      if (
        !applyApiErrors(
          error,
          form.setError,
          fields.map((f) => f.key),
        )
      )
        toast.error(errorMessage(error, t));
    }
  });

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t('onboarding.details')}</CardTitle>
        {editable && !editing && (
          <CardAction>
            <Button variant="outline" size="sm" onClick={() => setEditing(true)}>
              {t('common.edit')}
            </Button>
          </CardAction>
        )}
      </CardHeader>
      <CardContent>
        {editing ? (
          <form onSubmit={(e) => void save(e)} noValidate>
            <FieldGroup>
              {fields.map(({ key, label }) => (
                <Field key={key} data-invalid={form.formState.errors[key] ? true : undefined}>
                  <FieldLabel htmlFor={key}>{label}</FieldLabel>
                  <Input id={key} {...form.register(key)} />
                  <FieldError errors={[form.formState.errors[key]]} />
                </Field>
              ))}
              <div className="flex gap-2">
                <Button type="submit" disabled={update.isPending}>
                  {update.isPending ? t('common.saving') : t('common.save')}
                </Button>
                <Button type="button" variant="ghost" onClick={() => setEditing(false)}>
                  {t('common.cancel')}
                </Button>
              </div>
            </FieldGroup>
          </form>
        ) : (
          <dl className="grid gap-3 sm:grid-cols-3">
            {fields.map(({ key, label }) => (
              <div key={key}>
                <dt className="text-xs text-muted-foreground">{label}</dt>
                <dd className="text-sm font-medium">{merchant[key] || t('common.notAvailable')}</dd>
              </div>
            ))}
          </dl>
        )}
      </CardContent>
    </Card>
  );
}
