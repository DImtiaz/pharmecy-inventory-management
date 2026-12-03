import { useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useT } from '@/lib/i18n';

type Props = {
    trigger: ReactNode;
    title: string;
    description?: ReactNode;
    confirmLabel?: string;
    destructive?: boolean;
    /** When set, asks for a reason and passes it to onConfirm. */
    reasonLabel?: string;
    onConfirm: (reason: string) => void;
};

export function ConfirmDialog({
    trigger,
    title,
    description,
    confirmLabel,
    destructive = true,
    reasonLabel,
    onConfirm,
}: Props) {
    const t = useT();
    const [open, setOpen] = useState(false);
    const [reason, setReason] = useState('');

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    {description && (
                        <DialogDescription>{description}</DialogDescription>
                    )}
                </DialogHeader>
                {reasonLabel && (
                    <div className="grid gap-2">
                        <Label htmlFor="confirm-reason">{reasonLabel}</Label>
                        <Input
                            id="confirm-reason"
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            autoFocus
                        />
                    </div>
                )}
                <DialogFooter>
                    <Button variant="outline" onClick={() => setOpen(false)}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        variant={destructive ? 'destructive' : 'default'}
                        disabled={!!reasonLabel && reason.trim().length < 3}
                        onClick={() => {
                            onConfirm(reason);
                            setOpen(false);
                            setReason('');
                        }}
                    >
                        {confirmLabel ?? t('Confirm')}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
