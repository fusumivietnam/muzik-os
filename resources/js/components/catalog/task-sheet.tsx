import { useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';

export default function TaskSheet({
    title,
    description,
    action,
    children,
    open: controlledOpen,
    onOpenChange,
}: {
    title: string;
    description: string;
    action: string;
    children: ReactNode;
    open?: boolean;
    onOpenChange?: (open: boolean) => void;
}) {
    const [localOpen, setLocalOpen] = useState(false);
    const open = controlledOpen ?? localOpen;
    const setOpen = onOpenChange ?? setLocalOpen;

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetTrigger asChild>
                <Button type="button" variant="outline" size="sm">
                    {action}
                </Button>
            </SheetTrigger>
            <SheetContent className="w-full max-w-full overflow-y-auto sm:max-w-xl">
                <SheetHeader className="pr-12">
                    <SheetTitle>{title}</SheetTitle>
                    <SheetDescription>{description}</SheetDescription>
                </SheetHeader>
                <div className="min-w-0 space-y-4 px-4 pb-8">{children}</div>
            </SheetContent>
        </Sheet>
    );
}
