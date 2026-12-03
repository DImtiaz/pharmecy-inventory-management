import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Field } from '@/components/field';
import { Page, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useT } from '@/lib/i18n';

type CustomerForm = { id?: number; name: string; phone: string; address: string; notes: string };

export default function CustomerFormPage({ customer }: { customer: CustomerForm | null }) {
    const t = useT();
    const form = useForm<CustomerForm>(customer ?? { name: '', phone: '', address: '', notes: '' });
    const { data, setData, errors } = form;

    const submit = (e: FormEvent) => {
        e.preventDefault();

        if (customer?.id) {
            form.put(`/customers/${customer.id}`);
        } else {
            form.post('/customers');
        }
    };

    return (
        <Page>
            <Head title={t('Customer')} />
            <PageHeader
                title={customer ? t('Edit customer') : t('Add customer')}
                description={t('Only name, phone and address are kept. No prescriptions or health data.')}
            />
            <form onSubmit={submit} className="max-w-xl">
                <Card>
                    <CardContent className="grid gap-4">
                        <Field label={t('Name')} htmlFor="name" error={errors.name}>
                            <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} autoFocus required />
                        </Field>
                        <Field label={t('Phone')} htmlFor="phone" error={errors.phone} hint="01XXXXXXXXX">
                            <Input id="phone" inputMode="numeric" maxLength={11} value={data.phone} onChange={(e) => setData('phone', e.target.value.replace(/\D/g, ''))} required />
                        </Field>
                        <Field label={t('Address')} htmlFor="address" error={errors.address}>
                            <Input id="address" value={data.address} onChange={(e) => setData('address', e.target.value)} />
                        </Field>
                        <Field label={t('Notes')} htmlFor="notes" error={errors.notes}>
                            <Textarea id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                        </Field>
                        <div className="flex gap-2">
                            <Button type="submit" disabled={form.processing}>{t('Save')}</Button>
                            <Button variant="outline" asChild>
                                <Link href={customer?.id ? `/customers/${customer.id}` : '/customers'}>{t('Cancel')}</Link>
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </form>
        </Page>
    );
}

CustomerFormPage.layout = {
    breadcrumbs: [{ title: 'Customers', href: '/customers' }],
};
