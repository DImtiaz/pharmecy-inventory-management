import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Field } from '@/components/field';
import { Page, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useT } from '@/lib/i18n';

type SupplierForm = {
    id?: number;
    name: string;
    company: string;
    phone: string;
    address: string;
    opening_due: string;
    notes: string;
};

export default function SupplierFormPage({ supplier }: { supplier: SupplierForm | null }) {
    const t = useT();
    const form = useForm<SupplierForm>(
        supplier ?? { name: '', company: '', phone: '', address: '', opening_due: '0', notes: '' },
    );
    const { data, setData, errors } = form;

    const submit = (e: FormEvent) => {
        e.preventDefault();

        if (supplier?.id) {
            form.put(`/suppliers/${supplier.id}`);
        } else {
            form.post('/suppliers');
        }
    };

    return (
        <Page>
            <Head title={t('Supplier')} />
            <PageHeader title={supplier ? t('Edit supplier') : t('Add supplier')} />
            <form onSubmit={submit} className="max-w-2xl">
                <Card>
                    <CardContent className="grid gap-4 md:grid-cols-2">
                        <Field label={t('Name')} htmlFor="name" error={errors.name}>
                            <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} autoFocus required />
                        </Field>
                        <Field label={t('Company represented')} htmlFor="company" error={errors.company}>
                            <Input id="company" value={data.company} onChange={(e) => setData('company', e.target.value)} />
                        </Field>
                        <Field label={t('Phone')} htmlFor="phone" error={errors.phone} hint="01XXXXXXXXX">
                            <Input id="phone" inputMode="numeric" maxLength={11} value={data.phone} onChange={(e) => setData('phone', e.target.value.replace(/\D/g, ''))} />
                        </Field>
                        <Field label={t('Opening due')} htmlFor="opening_due" error={errors.opening_due}>
                            <Input id="opening_due" type="number" step="0.01" min={0} value={data.opening_due} onChange={(e) => setData('opening_due', e.target.value)} />
                        </Field>
                        <Field label={t('Address')} htmlFor="address" error={errors.address} className="md:col-span-2">
                            <Input id="address" value={data.address} onChange={(e) => setData('address', e.target.value)} />
                        </Field>
                        <Field label={t('Notes')} htmlFor="notes" error={errors.notes} className="md:col-span-2">
                            <Textarea id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                        </Field>
                        <div className="flex gap-2 md:col-span-2">
                            <Button type="submit" disabled={form.processing}>{t('Save')}</Button>
                            <Button variant="outline" asChild>
                                <Link href={supplier?.id ? `/suppliers/${supplier.id}` : '/suppliers'}>{t('Cancel')}</Link>
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </form>
        </Page>
    );
}

SupplierFormPage.layout = {
    breadcrumbs: [{ title: 'Suppliers', href: '/suppliers' }],
};
