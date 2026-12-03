import { Head, useForm } from '@inertiajs/react';
import { Field, NativeSelect } from '@/components/field';
import { Page, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useT } from '@/lib/i18n';

type EditUser = { id: number; name: string; email: string; role: 'owner' | 'salesman'; is_active: boolean };

export default function UserForm({ user }: { user: EditUser | null }) {
    const t = useT();
    const form = useForm({
        name: user?.name ?? '',
        email: user?.email ?? '',
        role: user?.role ?? 'salesman',
        is_active: user?.is_active ?? true,
        password: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (user) {
            form.put(`/users/${user.id}`);
        } else {
            form.post('/users');
        }
    };

    return (
        <Page>
            <Head title={user ? t('Edit user') : t('New user')} />
            <PageHeader title={user ? t('Edit user') : t('New user')} />
            <Card className="max-w-xl">
                <CardContent>
                    <form onSubmit={submit} className="grid gap-4">
                        <Field label={t('Name')} htmlFor="name" error={form.errors.name}>
                            <Input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} autoFocus />
                        </Field>
                        <Field label={t('Email (used to log in)')} htmlFor="email" error={form.errors.email}>
                            <Input id="email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                        </Field>
                        <Field label={t('Role')} htmlFor="role" error={form.errors.role}>
                            <NativeSelect id="role" value={form.data.role} onChange={(e) => form.setData('role', e.target.value as EditUser['role'])}>
                                <option value="salesman">{t('Salesman')}</option>
                                <option value="owner">{t('Owner')}</option>
                            </NativeSelect>
                        </Field>
                        <Field
                            label={user ? t('New password (leave empty to keep)') : t('Password')}
                            htmlFor="password"
                            error={form.errors.password}
                        >
                            <Input id="password" type="password" autoComplete="new-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                        </Field>
                        <div className="flex items-center gap-2">
                            <Checkbox id="is_active" checked={form.data.is_active} onCheckedChange={(c) => form.setData('is_active', c === true)} />
                            <Label htmlFor="is_active">{t('Active (can log in)')}</Label>
                        </div>
                        <div>
                            <Button disabled={form.processing}>{t('Save')}</Button>
                        </div>
                    </form>
                </CardContent>
            </Card>
        </Page>
    );
}

UserForm.layout = { breadcrumbs: [{ title: 'Users', href: '/users' }] };
