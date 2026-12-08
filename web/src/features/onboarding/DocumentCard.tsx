import { ExternalLinkIcon, FileTextIcon, Loader2Icon, Trash2Icon, UploadIcon } from 'lucide-react';
import { useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import {
  KYC_MAX_UPLOAD_KB,
  KYC_MIME_TYPES,
  type KycDocType,
  type KycDocument,
} from '@paydesk/shared';
import { useDeleteDocument, useUploadDocument } from '@/api/merchant';
import { StatusPill } from '@/components/StatusPill';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { errorMessage } from '@/lib/errors';
import { formatBytes } from '@/lib/format';

const MAX_MB = KYC_MAX_UPLOAD_KB / 1024;

/** One required document on the checklist: status, notes, upload/replace/remove. */
export function DocumentCard({
  docType,
  document,
  editable,
}: {
  docType: KycDocType;
  document: KycDocument | null;
  editable: boolean;
}) {
  const { t } = useTranslation();
  const input = useRef<HTMLInputElement>(null);
  const upload = useUploadDocument();
  const remove = useDeleteDocument();
  const canChange = editable && document?.status !== 'approved';

  function onFile(file: File | undefined) {
    if (!file) return;
    // Quick client-side checks; the API re-checks the actual content.
    if (!(KYC_MIME_TYPES as readonly string[]).includes(file.type)) {
      toast.error(t('kyc.fileWrongType'));
      return;
    }
    if (file.size > KYC_MAX_UPLOAD_KB * 1024) {
      toast.error(t('kyc.fileTooLarge', { size: MAX_MB }));
      return;
    }
    upload.mutate(
      { docType, file },
      {
        onSuccess: () => toast.success(t('kyc.uploaded')),
        onError: (e) => toast.error(errorMessage(e, t)),
      },
    );
  }

  return (
    <Card size="sm">
      <CardContent className="flex flex-col gap-3 sm:flex-row sm:items-start">
        <span className="flex size-10 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
          <FileTextIcon className="size-5" aria-hidden="true" />
        </span>

        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-2">
            <h3 className="text-base">{t(`kyc.docType.${docType}`)}</h3>
            {document && <StatusPill kind="kyc" status={document.status} />}
          </div>
          <p className="text-sm text-muted-foreground">{t(`kyc.docHint.${docType}`)}</p>

          {document ? (
            <p className="mt-1 truncate text-sm">
              <a
                href={document.url}
                target="_blank"
                rel="noreferrer"
                className="inline-flex items-center gap-1 text-primary underline-offset-4 hover:underline"
              >
                {document.original_name}
                <ExternalLinkIcon className="size-3.5" aria-hidden="true" />
              </a>{' '}
              <span className="text-muted-foreground">· {formatBytes(document.size)}</span>
            </p>
          ) : (
            <p className="mt-1 text-xs text-muted-foreground">
              {t('kyc.fileRules', { size: MAX_MB })}
            </p>
          )}

          {document?.status === 'rejected' && document.reject_reason && (
            <p className="mt-2 rounded-md bg-tone-danger-bg px-3 py-2 text-sm text-tone-danger">
              <span className="font-medium">{t('kyc.rejectReason')}:</span> {document.reject_reason}
            </p>
          )}
          {document?.verification_note && (
            <p className="mt-2 text-xs text-muted-foreground">
              <span className="font-medium">{t('kyc.verificationNote')}:</span>{' '}
              {document.verification_note}
            </p>
          )}
        </div>

        {canChange && (
          <div className="flex shrink-0 gap-2">
            <input
              ref={input}
              type="file"
              accept={KYC_MIME_TYPES.join(',')}
              className="sr-only"
              tabIndex={-1}
              aria-hidden="true"
              onChange={(e) => {
                onFile(e.target.files?.[0]);
                e.target.value = '';
              }}
            />
            <Button
              variant={document ? 'outline' : 'default'}
              size="sm"
              disabled={upload.isPending}
              onClick={() => input.current?.click()}
              aria-label={`${document ? t('kyc.replace') : t('kyc.upload')}: ${t(`kyc.docType.${docType}`)}`}
            >
              {upload.isPending ? (
                <Loader2Icon className="animate-spin" aria-hidden="true" />
              ) : (
                <UploadIcon aria-hidden="true" />
              )}
              {upload.isPending
                ? t('kyc.uploading')
                : document
                  ? t('kyc.replace')
                  : t('kyc.upload')}
            </Button>
            {document && (
              <Button
                variant="ghost"
                size="sm"
                disabled={remove.isPending}
                aria-label={`${t('common.delete')}: ${t(`kyc.docType.${docType}`)}`}
                onClick={() => {
                  if (!window.confirm(t('kyc.deleteConfirm'))) return;
                  remove.mutate(document.id, {
                    onSuccess: () => toast.success(t('kyc.deleted')),
                    onError: (e) => toast.error(errorMessage(e, t)),
                  });
                }}
              >
                <Trash2Icon aria-hidden="true" />
              </Button>
            )}
          </div>
        )}
      </CardContent>
    </Card>
  );
}
