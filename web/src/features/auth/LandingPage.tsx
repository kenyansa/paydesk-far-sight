import { ArrowRightIcon, BuildingIcon, LandmarkIcon, SmartphoneIcon } from 'lucide-react';
import { Link } from 'react-router';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

/**
 * Landing / choose path (spec 6.2): private business or government entity,
 * a payer account for people paying merchants, plus log in.
 */
export default function LandingPage() {
  const { t } = useTranslation();

  const paths = [
    {
      type: 'private',
      icon: BuildingIcon,
      title: t('landing.privateTitle'),
      body: t('landing.privateBody'),
    },
    {
      type: 'government',
      icon: LandmarkIcon,
      title: t('landing.governmentTitle'),
      body: t('landing.governmentBody'),
    },
  ] as const;

  return (
    <div className="mx-auto max-w-3xl">
      <section className="mb-10 text-center">
        <h1 className="text-3xl sm:text-4xl">{t('landing.title')}</h1>
        <p className="mx-auto mt-3 max-w-2xl text-muted-foreground">{t('landing.subtitle')}</p>
      </section>

      <h2 className="mb-4 text-center text-lg">{t('landing.choosePath')}</h2>
      <div className="grid gap-4 sm:grid-cols-2">
        {paths.map(({ type, icon: Icon, title, body }) => (
          <Card key={type} className="transition-shadow hover:shadow-md">
            <CardHeader>
              <span className="mb-2 flex size-10 items-center justify-center rounded-md bg-accent text-accent-foreground">
                <Icon className="size-5" aria-hidden="true" />
              </span>
              <CardTitle role="heading" aria-level={2}>
                {title}
              </CardTitle>
              <CardDescription>{body}</CardDescription>
            </CardHeader>
            <CardContent>
              <Button asChild className="w-full">
                <Link to={`/register?type=${type}`}>
                  {t('landing.start')}
                  <ArrowRightIcon aria-hidden="true" />
                </Link>
              </Button>
            </CardContent>
          </Card>
        ))}
      </div>

      <Card className="mt-4">
        <CardHeader className="sm:flex-row sm:items-center sm:justify-between sm:gap-6">
          <div className="flex items-start gap-3">
            <span className="flex size-10 shrink-0 items-center justify-center rounded-md bg-accent text-accent-foreground">
              <SmartphoneIcon className="size-5" aria-hidden="true" />
            </span>
            <div className="flex flex-col gap-1.5">
              <CardTitle role="heading" aria-level={2}>
                {t('landing.payerTitle')}
              </CardTitle>
              <CardDescription>{t('landing.payerBody')}</CardDescription>
            </div>
          </div>
          <Button asChild variant="outline" className="mt-3 shrink-0 sm:mt-0">
            <Link to="/register?type=payer">
              {t('landing.payerStart')}
              <ArrowRightIcon aria-hidden="true" />
            </Link>
          </Button>
        </CardHeader>
      </Card>

      <p className="mt-8 text-center text-sm text-muted-foreground">
        {t('landing.haveAccount')}{' '}
        <Link to="/login" className="font-medium text-primary underline-offset-4 hover:underline">
          {t('landing.logIn')}
        </Link>
      </p>
    </div>
  );
}
