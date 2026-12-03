import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { Field, NativeSelect } from '@/components/field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { money } from '@/lib/format';
import { useT } from '@/lib/i18n';

const METHODS = ['cash', 'bkash', 'nagad', 'card', 'bank'];

/** Record a money payment (supplier payment or customer baki receipt). */
export function PaymentDialog({
    url,
    title,
    due,
    trigger,
}: {
    url: string;
    title: string;
    due: string;
    trigger: ReactNode;
}) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const today = new Date().toISOString().slice(0, 10);
    const form = useForm({ amount: '', method: 'cash', paid_on: today, note: '' });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post(url, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setOpen(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="grid gap-4">
                    <DialogHeader>
                        <DialogTitle>{title}</DialogTitle>
                    </DialogHeader>
                    <p className="text-sm text-muted-foreground">
                        {t('Current due')}: <span className="font-semibold">{money(due)}</span>
                    </p>
                    <Field label={t('Amount')} htmlFor="pay-amount" error={form.errors.amount}>
                        <Input id="pay-amount" type="number" step="0.01" min="0.01" autoFocus value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} />
                    </Field>
                    <Field label={t('Payment method')} htmlFor="pay-method" error={form.errors.method}>
                        <NativeSelect id="pay-method" value={form.data.method} onChange={(e) => form.setData('method', e.target.value)}>
                            {METHODS.map((m) => (
                                <option key={m} value={m}>{t(m)}</option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label={t('Date')} htmlFor="pay-date" error={form.errors.paid_on}>
                        <Input id="pay-date" type="date" max={today} value={form.data.paid_on} onChange={(e) => form.setData('paid_on', e.target.value)} />
                    </Field>
                    <Field label={t('Note')} htmlFor="pay-note" error={form.errors.note}>
                        <Input id="pay-note" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} />
                    </Field>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setOpen(false)}>{t('Cancel')}</Button>
                        <Button type="submit" disabled={form.processing}>{t('Save')}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
