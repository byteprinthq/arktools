import { Button, Dialog, Input } from '@pterodactyl/sdk';
import { useState, type ReactNode } from 'react';
import type { Restart } from './api';
import { Box, Field, Picks, Shut, Wrong } from './ui';
import { useWords } from './words';
import { mark } from './mark';

const times = [30, 15, 10, 5, 2, 1];

/**
 * The one window before something changes: what will happen, and, when the server runs, how the players are warned before it stops.
 * `later` offers to write it now and leave the restart for another time.
 */
export function Apply({
    open,
    title,
    go,
    running,
    later,
    pending,
    error,
    danger,
    disabled,
    onClose,
    onGo,
    children,
}: {
    open: boolean;
    title: string;
    go: string;
    running: boolean;
    later?: boolean;
    pending: boolean;
    error: unknown;
    danger?: boolean;
    disabled?: boolean;
    onClose: () => void;
    onGo: (restart: Restart | null) => void;
    children?: ReactNode;
}) {
    const { t } = useWords();
    const [minutes, setMinutes] = useState<number[]>([5, 1]);
    const [message, setMessage] = useState<string | null>(null);
    const said = message ?? t('restart.first');

    return (
        <Box open={open} onClose={onClose} title={title} busy={pending}>
            <div ref={mark} className='arktl-form'>
                {children}
                {running ? (
                    <>
                        <p className='arktl-quiet'>{t('restart.about')}</p>
                        <Picks label={t('restart.minutes')} picked={minutes} onChange={setMinutes} options={times.map((value) => ({ value, label: t('restart.minute', { count: value }) }))} />
                        {minutes.length > 0 && (
                            <Field label={t('restart.message')} help={t('restart.message_help', { place: '{minutes}' })}>
                                {(id, about) => <Input id={id} aria-describedby={about} value={said} maxLength={200} onChange={(event) => setMessage(event.target.value)} />}
                            </Field>
                        )}
                    </>
                ) : (
                    <p className='arktl-quiet'>{t('restart.off')}</p>
                )}
                <Wrong error={error} />
            </div>
            <Dialog.Footer>
                <Shut busy={pending} />
                {running && later && (
                    <Button isSecondary color='grey' className='arktl-text' disabled={pending || disabled} onClick={() => onGo(null)}>
                        {t('restart.later')}
                    </Button>
                )}
                <Button color={danger ? 'red' : undefined} isLoading={pending} disabled={disabled} onClick={() => onGo(running ? { minutes, message: said } : null)}>
                    {running ? t('restart.go', { name: go }) : go}
                </Button>
            </Dialog.Footer>
        </Box>
    );
}
