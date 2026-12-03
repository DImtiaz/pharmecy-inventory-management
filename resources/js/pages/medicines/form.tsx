import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Field, NativeSelect } from '@/components/field';
import { Page, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useT } from '@/lib/i18n';
import type { IdName, MedicineForm } from '@/types/models';

type Props = {
    medicine: MedicineForm | null;
    forms: string[];
    manufacturers: IdName[];
    categories: IdName[];
};

const blank: MedicineForm = {
    brand_name: '',
    generic_name: '',
    strength: '',
    dosage_form: 'tablet',
    manufacturer_id: '',
    category_id: '',
    barcodes: '',
    rack_location: '',
    reorder_level: '0',
    units_per_strip: '10',
    strips_per_box: '10',
    latest_mrp: '0',
    prescription_required: false,
    controlled: false,
    is_active: true,
};

export default function MedicineFormPage({
    medicine,
    forms,
    manufacturers,
    categories,
}: Props) {
    const t = useT();
    const form = useForm<MedicineForm>(medicine ?? blank);
    const { data, setData, errors, processing } = form;

    const submit = (e: FormEvent) => {
        e.preventDefault();

        if (medicine?.id) {
            form.put(`/medicines/${medicine.id}`);
        } else {
            form.post('/medicines');
        }
    };

    const perBox =
        (Number(data.units_per_strip) || 1) * (Number(data.strips_per_box) || 0);

    return (
        <Page>
            <Head title={medicine ? t('Edit medicine') : t('Add medicine')} />
            <PageHeader
                title={medicine ? t('Edit medicine') : t('Add medicine')}
            />
            <form onSubmit={submit} className="max-w-3xl">
                <Card>
                    <CardContent className="grid gap-4 md:grid-cols-2">
                        <Field label={t('Brand name')} htmlFor="brand_name" error={errors.brand_name}>
                            <Input id="brand_name" value={data.brand_name} onChange={(e) => setData('brand_name', e.target.value)} autoFocus required />
                        </Field>
                        <Field label={t('Generic name')} htmlFor="generic_name" error={errors.generic_name}>
                            <Input id="generic_name" value={data.generic_name} onChange={(e) => setData('generic_name', e.target.value)} required />
                        </Field>
                        <Field label={t('Strength')} htmlFor="strength" error={errors.strength}>
                            <Input id="strength" placeholder="500 mg" value={data.strength} onChange={(e) => setData('strength', e.target.value)} />
                        </Field>
                        <Field label={t('Dosage form')} htmlFor="dosage_form" error={errors.dosage_form}>
                            <NativeSelect id="dosage_form" value={data.dosage_form} onChange={(e) => setData('dosage_form', e.target.value)}>
                                {forms.map((f) => (
                                    <option key={f} value={f}>{f}</option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field label={t('Manufacturer')} htmlFor="manufacturer_id" error={errors.manufacturer_id}>
                            <NativeSelect id="manufacturer_id" value={data.manufacturer_id} onChange={(e) => setData('manufacturer_id', e.target.value)}>
                                <option value="">—</option>
                                {manufacturers.map((m) => (
                                    <option key={m.id} value={m.id}>{m.name}</option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field label={t('Category')} htmlFor="category_id" error={errors.category_id}>
                            <NativeSelect id="category_id" value={data.category_id} onChange={(e) => setData('category_id', e.target.value)}>
                                <option value="">—</option>
                                {categories.map((c) => (
                                    <option key={c.id} value={c.id}>{c.name}</option>
                                ))}
                            </NativeSelect>
                        </Field>
                        <Field label={t('Pieces per strip')} htmlFor="units_per_strip" error={errors.units_per_strip} hint={t('Leave empty if not sold in strips (e.g. syrup).')}>
                            <Input id="units_per_strip" type="number" min={1} value={data.units_per_strip} onChange={(e) => setData('units_per_strip', e.target.value)} />
                        </Field>
                        <Field
                            label={t('Strips per box')}
                            htmlFor="strips_per_box"
                            error={errors.strips_per_box}
                            hint={perBox > 0 ? t('1 box = :n pieces', { n: perBox }) : t('Leave empty if there is no box level.')}
                        >
                            <Input id="strips_per_box" type="number" min={1} value={data.strips_per_box} onChange={(e) => setData('strips_per_box', e.target.value)} />
                        </Field>
                        <Field label={t('MRP per piece')} htmlFor="latest_mrp" error={errors.latest_mrp}>
                            <Input id="latest_mrp" type="number" step="0.01" min={0} value={data.latest_mrp} onChange={(e) => setData('latest_mrp', e.target.value)} />
                        </Field>
                        <Field label={t('Reorder level (pieces)')} htmlFor="reorder_level" error={errors.reorder_level}>
                            <Input id="reorder_level" type="number" min={0} value={data.reorder_level} onChange={(e) => setData('reorder_level', e.target.value)} />
                        </Field>
                        <Field label={t('Rack')} htmlFor="rack_location" error={errors.rack_location}>
                            <Input id="rack_location" placeholder="A1" value={data.rack_location} onChange={(e) => setData('rack_location', e.target.value)} />
                        </Field>
                        <Field label={t('Barcode(s)')} htmlFor="barcodes" error={errors.barcodes} hint={t('Separate several barcodes with commas.')}>
                            <Input id="barcodes" value={data.barcodes} onChange={(e) => setData('barcodes', e.target.value)} />
                        </Field>
                        <div className="flex flex-wrap gap-6 md:col-span-2">
                            {(
                                [
                                    ['prescription_required', 'Prescription required'],
                                    ['controlled', 'Controlled drug'],
                                    ['is_active', 'Active'],
                                ] as const
                            ).map(([key, label]) => (
                                <div key={key} className="flex items-center gap-2">
                                    <Checkbox id={key} checked={data[key]} onCheckedChange={(c) => setData(key, c === true)} />
                                    <Label htmlFor={key}>{t(label)}</Label>
                                </div>
                            ))}
                        </div>
                        <div className="flex gap-2 md:col-span-2">
                            <Button type="submit" disabled={processing}>
                                {t('Save')}
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={medicine?.id ? `/medicines/${medicine.id}` : '/medicines'}>
                                    {t('Cancel')}
                                </Link>
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </form>
        </Page>
    );
}

MedicineFormPage.layout = {
    breadcrumbs: [{ title: 'Medicines', href: '/medicines' }],
};
