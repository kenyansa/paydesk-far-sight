import { Link } from 'react-router';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';

export default function NotFoundPage() {
  const { t } = useTranslation();
  return (
    <div className="flex flex-col items-center gap-3 py-16 text-center">
      <h1 className="text-2xl">{t('errors.notFound')}</h1>
      <p className="text-muted-foreground">{t('errors.notFoundBody')}</p>
      <Button asChild>
        <Link to="/home">{t('errors.goHome')}</Link>
      </Button>
    </div>
  );
}
