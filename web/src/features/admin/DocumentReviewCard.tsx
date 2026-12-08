import { CheckIcon, EyeIcon, ExternalLinkIcon, XIcon } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import type { KycDocType, KycDocument } from '@paydesk/shared';
import { useDocumentDecision } from '@/api/admin';
import { StatusPill } from '@/components/StatusPill';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { errorMessage } from '@/lib/errors';
import { formatBytes, formatDateTime } from '@/lib/format';
import { ReasonDialog } from '@/components/ReasonDialog';

/** One document in the admin review: preview, verification note, approve/reject. */
export function DocumentReviewCard({
  merchantId,
  docType,
  document,
  canDecide,
}: {
  merchantId: number;
  docType: KycDocType;
  document: KycDocument | null;
  canDecide: boolean;
}) {
  const { t, i18n } = useTranslation();
  const decide = useDocumentDecision(merchantId);
  const [previewOpen, setPreviewOpen] = useState(false);
  const [rejectOpen, setRejectOpen] = useState(false);
  const label = t(`kyc.docType.${docType}`);
  const locale = i18n.resolvedLanguage === 'sw' ? 'sw-KE' : 'en-KE';

  function submit(decision: 'approved' | 'rejected', reason?: string) {
    if (!document) return;
    decide.mutate(
      { documentId: document.id, decision, reason },
      {
        onSuccess: () => {
          toast.success(t('admin.merchant.docDecided'));
          setRejectOpen(false);
        },
        onError: (e) => toast.error(errorMessage(e, t)),
      },
    );
  }

  return (
    <Card size="sm">
      <CardContent className="flex flex-col gap-3 sm:flex-row sm:items-start">
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-2">
            <h3 className="text-base">{label}</h3>
            {document ? (
              <StatusPill kind="kyc" status={document.status} />
            ) : (
              <span className="text-sm text-muted-foreground">
                {t('admin.merchant.noDocument')}
              </span>
            )}
          </div>
          {document && (
            <>
              <p className="mt-1 truncate text-sm">
                {document.original_name}{' '}
                <span className="text-muted-foreground">
                  · {formatBytes(document.size)} · {formatDateTime(document.uploaded_at, locale)}
                </span>
              </p>
              {document.verification_note && (
                <p className="mt-1 text-xs text-muted-foreground">
                  <span className="font-medium">{t('kyc.verificationNote')}:</span>{' '}
                  {document.verification_note}
                </p>
              )}
              {document.reject_reason && (
                <p className="mt-2 rounded-md bg-tone-danger-bg px-3 py-2 text-sm text-tone-danger">
                  <span className="font-medium">{t('kyc.rejectReason')}:</span>{' '}
                  {document.reject_reason}
                </p>
              )}
            </>
          )}
        </div>

        {document && (
          <div className="flex shrink-0 flex-wrap gap-2">
            <Button
              variant="outline"
              size="sm"
              onClick={() => setPreviewOpen(true)}
              aria-label={`${t('admin.merchant.preview')}: ${label}`}
            >
              <EyeIcon aria-hidden="true" />
              {t('admin.merchant.preview')}
            </Button>
            {canDecide && (
              <>
                <Button
                  size="sm"
                  disabled={decide.isPending || document.status === 'approved'}
                  onClick={() => submit('approved')}
                  aria-label={`${t('admin.merchant.approveDoc')}: ${label}`}
                >
                  <CheckIcon aria-hidden="true" />
                  {t('admin.merchant.approveDoc')}
                </Button>
                <Button
                  variant="outline"
                  size="sm"
                  disabled={decide.isPending || document.status === 'rejected'}
                  onClick={() => setRejectOpen(true)}
                  aria-label={`${t('admin.merchant.rejectDoc')}: ${label}`}
                >
                  <XIcon aria-hidden="true" />
                  {t('admin.merchant.rejectDoc')}
                </Button>
              </>
            )}
          </div>
        )}
      </CardContent>

      {document && (
        <Dialog open={previewOpen} onOpenChange={setPreviewOpen}>
          <DialogContent className="sm:max-w-3xl">
            <DialogHeader>
              <DialogTitle>{label}</DialogTitle>
              <DialogDescription>
                <a
                  href={document.url}
                  target="_blank"
                  rel="noreferrer"
                  className="inline-flex items-center gap-1 text-primary underline-offset-4 hover:underline"
                >
                  {t('admin.merchant.openNewTab')}
                  <ExternalLinkIcon className="size-3.5" aria-hidden="true" />
                </a>
              </DialogDescription>
            </DialogHeader>
            {document.mime === 'application/pdf' ? (
              <iframe
                src={document.url}
                title={label}
                className="h-[70vh] w-full rounded-md border"
              />
            ) : (
              <img
                src={document.url}
                alt={label}
                className="max-h-[70vh] w-full rounded-md object-contain"
              />
            )}
          </DialogContent>
        </Dialog>
      )}

      <ReasonDialog
        open={rejectOpen}
        onOpenChange={setRejectOpen}
        title={t('admin.merchant.rejectDocTitle', { doc: label })}
        description={t('admin.merchant.rejectDocBody')}
        confirmLabel={t('admin.merchant.rejectDoc')}
        pending={decide.isPending}
        onConfirm={(reason) => submit('rejected', reason)}
      />
    </Card>
  );
}
