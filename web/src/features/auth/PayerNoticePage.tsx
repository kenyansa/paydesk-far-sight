import { SmartphoneIcon } from 'lucide-react';
import { useNavigate } from 'react-router';
import { useTranslation } from 'react-i18next';
import { useDemoInfo } from '@/api/auth';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useAuth } from './authContext';

/**
 * Payers sign in on the mobile app; the web portal tells them so. Where the
 * server also hosts the payer app's browser build (GET /demo payer_app_url,
 * e.g. the public demo), it links straight to it.
 */
export default function PayerNoticePage() {
  const { t } = useTranslation();
  const { signOut } = useAuth();
  const navigate = useNavigate();
  const payerAppUrl = useDemoInfo().data?.payer_app_url;

  return (
    <Card className="mx-auto max-w-md text-center">
      <CardHeader>
        <SmartphoneIcon className="mx-auto mb-2 size-8 text-brand" aria-hidden="true" />
        <CardTitle role="heading" aria-level={1}>
          {t('auth.payerOnWeb.title')}
        </CardTitle>
        <CardDescription>{t('auth.payerOnWeb.body')}</CardDescription>
      </CardHeader>
      <CardContent className="flex flex-col gap-2">
        {payerAppUrl && (
          <Button asChild>
            <a href={payerAppUrl}>{t('auth.payerOnWeb.openApp')}</a>
          </Button>
        )}
        <Button variant="outline" onClick={() => void signOut().then(() => navigate('/login'))}>
          {t('nav.signOut')}
        </Button>
      </CardContent>
    </Card>
  );
}
