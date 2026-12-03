import { Head, useForm } from '@inertiajs/react';
import { Field, NativeSelect } from '@/components/field';
import { Page, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useT } from '@/lib/i18n';

type Props = {
    shop: { name: string; address: string | null; phone: string | null; licence_no: string | null; logo_url: string | null };
    settings: {
        receipt_footer: string;
        max_discount_percent: number;
        near_expiry_days: number[];
        purchase_expiry_warning_months: number;
        price_change_warning_percent: number;
        printer_width: string;
        baki_reminders_auto: boolean;
    };
};

export default function ShopSettings({ shop, settings }: Props) {
    const t = useT();
    const form = useForm({
        name: shop.name,
        address: shop.address ?? '',
        phone: shop.phone ?? '',
        licence_no: shop.licence_no ?? '',
        logo: null as File | null,
        remove_logo: false,
        ...settings,
    });
    const errors = form.errors as Record<string, string | undefined>;

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/shop-settings', { forceFormData: true, preserveScroll: true });
    };

    return (
        <Page>
            <Head title={t('Shop settings')} />
            <PageHeader title={t('Shop settings')} />
            <form onSubmit={submit} className="grid max-w-3xl gap-4">
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('Shop (printed on receipts)')}</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4 sm:grid-cols-2">
                        <Field label={t('Shop name')} error={errors.name}>
                            <Input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                        </Field>
                        <Field label={t('Phone')} error={errors.phone}>
                            <Input value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} placeholder="01XXXXXXXXX" />
                        </Field>
                        <Field label={t('Address')} error={errors.address} className="sm:col-span-2">
                            <Input value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} />
                        </Field>
                        <Field label={t('Drug licence no.')} error={errors.licence_no}>
                            <Input value={form.data.licence_no} onChange={(e) => form.setData('licence_no', e.target.value)} />
                        </Field>
                        <Field label={t('Logo')} error={errors.logo}>
                            <div className="flex items-center gap-3">
                                {shop.logo_url && !form.data.remove_logo && <img src={shop.logo_url} alt="" className="h-10 w-10 rounded object-contain" />}
                                <Input type="file" accept="image/*" onChange={(e) => form.setData('logo', e.target.files?.[0] ?? null)} />
                            </div>
                            {shop.logo_url && (
                                <label className="mt-1 flex items-center gap-2 text-xs">
                                    <Checkbox checked={form.data.remove_logo} onCheckedChange={(c) => form.setData('remove_logo', c === true)} /> {t('Remove logo')}
                                </label>
                            )}
                        </Field>
                        <Field label={t('Receipt footer')} error={errors.receipt_footer} className="sm:col-span-2">
                            <Textarea rows={2} value={form.data.receipt_footer} onChange={(e) => form.setData('receipt_footer', e.target.value)} />
                        </Field>
                        <Field label={t('Receipt printer width')} error={errors.printer_width}>
                            <NativeSelect value={form.data.printer_width} onChange={(e) => form.setData('printer_width', e.target.value)}>
                                <option value="80mm">80 mm</option>
                                <option value="58mm">58 mm</option>
                            </NativeSelect>
                        </Field>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">{t('Sales, stock and alerts')}</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4 sm:grid-cols-2">
                        <Field label={t('Max discount for salesman (%)')} error={errors.max_discount_percent}>
                            <Input type="number" step="0.5" min={0} max={100} value={form.data.max_discount_percent} onChange={(e) => form.setData('max_discount_percent', Number(e.target.value))} />
                        </Field>
                        <Field label={t('Near-expiry alert thresholds (days)')} error={errors.near_expiry_days ?? errors['near_expiry_days.0']}>
                            <div className="flex gap-2">
                                {form.data.near_expiry_days.map((d, i) => (
                                    <Input
                                        key={i}
                                        type="number"
                                        min={1}
                                        value={d}
                                        onChange={(e) => form.setData('near_expiry_days', form.data.near_expiry_days.map((x, j) => (j === i ? Number(e.target.value) : x)))}
                                    />
                                ))}
                            </div>
                        </Field>
                        <Field label={t('Warn at purchase if expiry within (months)')} error={errors.purchase_expiry_warning_months}>
                            <Input type="number" min={0} value={form.data.purchase_expiry_warning_months} onChange={(e) => form.setData('purchase_expiry_warning_months', Number(e.target.value))} />
                        </Field>
                        <Field label={t('Warn if price changes more than (%)')} error={errors.price_change_warning_percent}>
                            <Input type="number" min={1} value={form.data.price_change_warning_percent} onChange={(e) => form.setData('price_change_warning_percent', Number(e.target.value))} />
                        </Field>
                        <div className="flex items-center gap-2 sm:col-span-2">
                            <Checkbox id="baki_auto" checked={form.data.baki_reminders_auto} onCheckedChange={(c) => form.setData('baki_reminders_auto', c === true)} />
                            <Label htmlFor="baki_auto">{t('Every morning, queue baki reminders for overdue customers (written to the SMS log)')}</Label>
                        </div>
                    </CardContent>
                </Card>
                <div>
                    <Button disabled={form.processing}>{t('Save settings')}</Button>
                </div>
            </form>
        </Page>
    );
}

ShopSettings.layout = { breadcrumbs: [{ title: 'Shop settings', href: '/shop-settings' }] };
