import { PageHeading, ServerContentBlock, useServerPermission } from '@pterodactyl/sdk';
import { useEffect, type ComponentType } from 'react';
import { useAddress } from './address';
import { Cluster } from './Cluster';
import { JobBar } from './Job';
import { Maps } from './Maps';
import { Mods } from './Mods';
import { Overview } from './Overview';
import { People } from './People';
import { Rates } from './Rates';
import { Saves } from './Saves';
import { useWords } from './words';

export type Go = (part: string) => void;

const parts: Record<string, ComponentType<{ go: Go }>> = { overview: Overview, map: Maps, mods: Mods, rates: Rates, people: People, saves: Saves, cluster: Cluster };

export default function Page() {
    const { t } = useWords();
    const people = useServerPermission('ext.arktools.people');
    const files = useServerPermission('file.read');
    const reads = useServerPermission('file.read-content');
    const open = ['overview', 'map', 'mods', files && reads && 'rates', people && files && reads && 'people', files && 'saves', 'cluster'].filter((one): one is string => typeof one === 'string');
    const [chosen, go] = useAddress();
    const part = open.includes(chosen) ? chosen : 'overview';
    const Part = parts[part]!;
    // On a phone the tabs scroll sideways.
    useEffect(() => {
        document.getElementById(`arktl-tab-${part}`)?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    }, [part]);

    return (
        <ServerContentBlock title={t('title')}>
            <PageHeading title={t('title')} description={t('about')} />
            <div className='arktl-page'>
                <JobBar />
                <div role='tablist' data-game-parts='1' aria-label={t('title')} className='arktl-tabs'>
                    {open.map((one, n) => (
                        <button
                            key={one}
                            type='button'
                            role='tab'
                            id={`arktl-tab-${one}`}
                            aria-selected={part === one}
                            aria-controls='arktl-part'
                            tabIndex={part === one ? 0 : -1}
                            className='arktl-tab'
                            onClick={() => go(one)}
                            onKeyDown={(event) => {
                                const right = getComputedStyle(event.currentTarget).direction === 'rtl' ? -1 : 1;
                                const step = event.key === 'ArrowRight' ? right : event.key === 'ArrowLeft' ? -right : 0;
                                if (!step) return;
                                const next = open[(n + step + open.length) % open.length]!;
                                go(next, true);
                                document.getElementById(`arktl-tab-${next}`)?.focus();
                            }}
                        >
                            {t(`tabs.${one}`)}
                        </button>
                    ))}
                </div>
                <div role='tabpanel' id='arktl-part' aria-labelledby={`arktl-tab-${part}`} key={part} className='arktl-part'>
                    <Part go={go} />
                </div>
            </div>
        </ServerContentBlock>
    );
}
