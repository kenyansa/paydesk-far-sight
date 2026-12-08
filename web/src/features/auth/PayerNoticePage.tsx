import { SmartphoneIcon } from 'lucide-react';
import { useNavigate } from 'react-router';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useAuth } from './authContext';

/** Payers sign in on the mobile app; the web portal tells them so. */
export default function PayerNoticePage() {
  const { t } = useTranslation();
  const { signOut } = useAuth();
  const navigate = useNavigate();

  return (
    <Card className="mx-auto max-w-md text-center">
      <CardHeader>
        <SmartphoneIcon className="mx-auto mb-2 size-8 text-brand" aria-hidden="true" />
        <CardTitle role="heading" aria-level={1}>
          {t('auth.payerOnWeb.title')}
        </CardTitle>
        <CardDescription>{t('auth.payerOnWeb.body')}</CardDescription>
      </CardHeader>
      <CardContent>
        <Button variant="outline" onClick={() => void signOut().then(() => navigate('/login'))}>
          {t('nav.signOut')}
        </Button>
      </CardContent>
    </Card>
  );
}
