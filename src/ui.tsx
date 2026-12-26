import { Button, cn, Dialog, Spinner } from '@pterodactyl/sdk';
import { X } from 'lucide-react';
import { createContext, useContext, useEffect, useId, useState, type ButtonHTMLAttributes, type Ref, type ComponentProps, type ReactNode } from 'react';
import { useWords } from './words';
import { mark, markClose } from './mark';

/** Loading and "did not work", the same everywhere. */
export function Pending({ error, again }: { error: unknown; again: () => void }) {
    const { t, problem } = useWords();
    return error ? (
        <div role='alert' className='arktl-problem'>
            <p>{problem(error)}</p>
            <Button isSecondary color='grey' onClick={again}>
                {t('again')}
            </Button>
        </div>
    ) : (
        <div className='arktl-waiting'>
            <Spinner />
        </div>
    );
}

export const Wrong = ({ error }: { error: unknown }) => {
    const { problem } = useWords();
    return error ? (
        <p role='alert' className='arktl-wrong'>
            {problem(error)}
        </p>
    ) : null;
};

/** A small dot in front of a word. The word says it, the colour only helps. */
export const Dot = ({ tone }: { tone: 'good' | 'bad' | 'warn' | 'busy' | 'off' }) => <span aria-hidden className={cn('arktl-dot', `arktl-dot-${tone}`)} />;

/** A button that is only its sign, without a box around it. */
export const Plain = ({ label, className, ref, ...rest }: { label: string; ref?: Ref<HTMLButtonElement> } & ButtonHTMLAttributes<HTMLButtonElement>) => (
    <button ref={ref} type='button' aria-label={label} title={label} className={cn('arktl-plain', className)} {...rest} />
);

const Leave = createContext<() => void>(() => {});

/**
 * The dialog of the panel with a close sign that has a name and no box around it. Escape, the sign, a click beside it and "Close" all do the same:
 * they close it, and only when something was entered that would be lost (`dirty`) they ask first. While it is being sent (`busy`) it stays.
 */
export function Box({ children, dirty, busy, onClose, ...rest }: ComponentProps<typeof Dialog> & { dirty?: boolean; busy?: boolean }) {
    const { t } = useWords();
    const [asks, setAsks] = useState(false);
    const leave = () => {
        if (busy) return;
        if (dirty) setAsks(true);
        else onClose();
    };
    return (
        <Leave.Provider value={leave}>
            <Dialog hideCloseIcon {...rest} onClose={leave}>
                {children}
                <Plain ref={markClose} label={t('close')} className='arktl-close' disabled={busy} onClick={leave}>
                    <X aria-hidden />
                </Plain>
                <Sure
                    open={asks && !!rest.open}
                    title={t('leave.title')}
                    go={t('leave.go')}
                    stay={t('leave.stay')}
                    onClose={() => setAsks(false)}
                    onGo={() => {
                        setAsks(false);
                        onClose();
                    }}
                >
                    {t('leave.about')}
                </Sure>
            </Dialog>
        </Leave.Provider>
    );
}

/** The button "Close" at the foot of a Box. */
export function Shut({ busy }: { busy?: boolean }) {
    const { t } = useWords();
    return (
        <Button isSecondary color='grey' disabled={busy} onClick={useContext(Leave)}>
            {t('close')}
        </Button>
    );
}

/** A question before something that cannot be taken back. The one of the panel says "Cancel" in every language. */
export function Sure({ open, title, go, stay, pending, error, onClose, onGo, children }: { open: boolean; title: string; go: string; stay?: string; pending?: boolean; error?: unknown; onClose: () => void; onGo: () => void; children: ReactNode }) {
    const { t } = useWords();
    return (
        <Dialog hideCloseIcon open={open} title={title} preventExternalClose={pending} onClose={onClose}>
            <span ref={mark} className='arktl-ask'>{children}</span>
            <Wrong error={error} />
            <Dialog.Footer>
                <Button isSecondary color='grey' disabled={pending} onClick={onClose}>
                    {stay ?? t('cancel')}
                </Button>
                <Button color='red' isLoading={pending} onClick={onGo}>
                    {go}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}

export function Field({ label, help, wrong, children }: { label: string; help?: ReactNode; wrong?: string | null; children: (id: string, described: string | undefined) => ReactNode }) {
    const id = useId();
    const about = help || wrong ? `${id}-about` : undefined;
    // The fields of the panel do not all pass this on, so it is set on the element itself.
    useEffect(() => {
        const field = document.getElementById(id);
        if (wrong) field?.setAttribute('aria-invalid', 'true');
        else field?.removeAttribute('aria-invalid');
    }, [id, wrong]);
    return (
        <div className='arktl-field'>
            <label htmlFor={id}>{label}</label>
            {children(id, about)}
            {about && (
                <p id={about} role={wrong ? 'alert' : undefined} className={wrong ? 'arktl-wrong' : 'arktl-quiet'}>
                    {wrong ?? help}
                </p>
            )}
        </div>
    );
}

/** After a button was pressed too early: to the first field with a sentence. */
export const toWrong = () =>
    setTimeout(() => {
        const root = document.querySelector('[role=dialog]') ? '[role=dialog]' : '.arktl-page';
        const field = document.querySelector<HTMLElement>(`${root} [aria-invalid=true]`);
        field?.focus();
        // A sentence without a field of its own, for example above a long list.
        if (!field) document.querySelector(`${root} .arktl-wrong[role=alert]`)?.scrollIntoView({ block: 'center' });
    }, 80);

/** One of several, as cards with a sentence each. The chosen one has the edge in the accent colour. `named`: the heading above says it already, so only a screen reader hears the label. */
export function Choice<T extends string>({ label, named, value, options, onChange }: { label: string; named?: boolean; value: T; options: { value: T; label: string; about?: string; disabled?: boolean }[]; onChange: (value: T) => void }) {
    const name = useId();
    return (
        <fieldset className='arktl-choice'>
            <legend className={named ? 'arktl-hidden' : undefined}>{label}</legend>
            <div>
                {options.map((one) => (
                    <label key={one.value} data-on={one.value === value || undefined} data-off={one.disabled || undefined}>
                        <input type='radio' name={name} checked={one.value === value} disabled={one.disabled} onChange={() => onChange(one.value)} />
                        <span className='arktl-choice-name'>{one.label}</span>
                        {one.about && <span className='arktl-quiet'>{one.about}</span>}
                    </label>
                ))}
            </div>
        </fieldset>
    );
}

/** Words that can be switched on and off, as small buttons. */
export function Picks<T extends string | number>({ label, options, picked, onChange }: { label: string; options: { value: T; label: string }[]; picked: T[]; onChange: (picked: T[]) => void }) {
    return (
        <div role='group' aria-label={label} className='arktl-picks'>
            {options.map(({ value, label }) => {
                const on = picked.includes(value);
                return (
                    <button key={value} type='button' aria-pressed={on} onClick={() => onChange(on ? picked.filter((one) => one !== value) : [...picked, value])}>
                        {label}
                    </button>
                );
            })}
        </div>
    );
}

export const Fact = ({ name, children }: { name: string; children: ReactNode }) => (
    <div className='arktl-fact'>
        <dt>{name}</dt>
        <dd>{children}</dd>
    </div>
);
