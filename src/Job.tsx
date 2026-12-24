import { Button, Card, toast } from '@pterodactyl/sdk';
import { useMutation } from '@tanstack/react-query';
import { useEffect, useRef } from 'react';
import { useAgain, useApi, useRead, type Job } from './api';
import { Dot, Wrong } from './ui';
import { number, useWords } from './words';

const steps = ['warn', 'save', 'stop', 'act', 'start'] as const;

/** What is happening to the server right now, step by step. Stays on top of every part. */
export function JobBar() {
    const { t, locale, problem } = useWords();
    const api = useApi();
    const again = useAgain();
    const { data } = useRead<{ job: Job | null; last: Job | null }>('/job', 'job', (found) => (found?.job ? 2500 : 15_000));
    const job = data?.job ?? null;
    const seen = useRef<number | null>(null);
    // The newest finished job when the page was opened. A change to a stopped server is over before it could be seen running.
    const known = useRef<number | null | undefined>(undefined);
    useEffect(() => {
        if (data) {
            if (known.current !== undefined && data.last && data.last.id !== known.current && data.last.note === 'unsure') toast.error(t('stops.unsure'));
            known.current = data.last?.id ?? null;
        }
        if (job) seen.current = job.id;
        else if (seen.current !== null && data?.last?.id === seen.current) {
            const { status, note } = data.last;
            seen.current = null;
            if (status === 'done' && note !== 'unsure') toast.success(t('job.done'));
            if (status === 'failed' || (status === 'cancelled' && note)) toast.error(t(`stops.${note ?? 'trouble'}`));
            again();
        }
    }, [job, data, again, t]);
    const cancel = useMutation({ mutationFn: () => api.post(`/job/${job!.id}/cancel`), onSuccess: again, onError: (error) => toast.error(problem(error)) });

    if (!job) return null;
    const at = steps.indexOf(job.step);

    return (
        <Card>
            <div className='arktl-job' role='status'>
                <div className='arktl-row-name'>
                    <Dot tone='busy' />
                    {t(`job.kind.${job.kind}`)}
                </div>
                <ol className='arktl-progress'>
                    {steps.map((step, n) => (
                        <li key={step} aria-current={n === at ? 'step' : undefined} data-done={n < at || undefined}>
                            {t(`job.step.${step}`)}
                        </li>
                    ))}
                </ol>
                {job.moving && <p className='arktl-quiet arktl-number'>{t('job.moving', { done: number(job.moving.done, locale), all: number(job.moving.all, locale) })}</p>}
                {job.cancellable && (
                    <Button isSecondary color='grey' className='arktl-text' isLoading={cancel.isPending} onClick={() => cancel.mutate()}>
                        {t(job.moving ? 'job.stop_moving' : job.kind === 'event_end' ? 'job.cancel_end' : 'job.cancel')}
                    </Button>
                )}
                <Wrong error={cancel.error} />
            </div>
        </Card>
    );
}
