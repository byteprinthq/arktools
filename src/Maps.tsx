import { Button, Card, Input } from '@pterodactyl/sdk';
import { useMutation } from '@tanstack/react-query';
import { useState } from 'react';
import { useAgain, useApi, useRead, type MapData, type Restart } from './api';
import { Apply } from './Restart';
import { Choice, Field, Pending, toWrong } from './ui';
import { useWords } from './words';

export function Maps() {
    const { t } = useWords();
    const api = useApi();
    const again = useAgain();
    const { data, error, refetch } = useRead<MapData>('/map', 'map');
    const [picked, setPicked] = useState<string | null>(null);
    const [modName, setModName] = useState('');
    const [modId, setModId] = useState('');
    const [tried, setTried] = useState(false);
    const [asking, setAsking] = useState(false);
    const act = useMutation({
        mutationFn: (restart: Restart | null) => api.post('/map', { map: picked === 'mod' ? modName.trim() : picked, mod: picked === 'mod' ? modId.trim() : null, restart }),
        onSuccess: () => {
            setAsking(false);
            setPicked(null);
            again();
        },
    });

    if (!data) return <Pending error={error} again={refetch} />;
    const current = data.current;
    const official = current in data.maps;
    const badName = picked === 'mod' && !/^[A-Za-z0-9_]{1,64}$/.test(modName.trim());
    const badId = picked === 'mod' && !/^\d{4,12}$/.test(modId.trim());
    const changes = picked !== null && (picked === 'mod' || picked !== current);
    const title = picked && picked !== 'mod' ? (data.maps[picked] ?? picked) : modName.trim();
    const about = (name: string) => [name === current ? t('maps.now') : '', data.worlds.includes(name) ? t('maps.world') : ''].filter(Boolean).join(', ');

    return (
        <div className='arktl-stack'>
            {!data.has && <Card>{t('maps.no_variable')}</Card>}
            <Card>
                <div className='arktl-stack'>
                    <p className='arktl-quiet'>{t('maps.about')}</p>
                    <Choice
                        label={t('maps.official')}
                        value={picked ?? current}
                        onChange={setPicked}
                        options={[
                            ...Object.entries(data.maps).map(([value, label]) => ({ value, label, about: about(value), disabled: !data.may })),
                            { value: 'mod', label: t('maps.mod'), about: !official && current ? t('maps.mod_now', { name: current }) : t('maps.mod_about'), disabled: !data.may || !data.mods },
                        ]}
                    />
                    {picked === 'mod' && (
                        <div className='arktl-fields'>
                            <Field label={t('maps.number')} help={t(`maps.number_${data.edition}`)} wrong={tried && badId ? t('stops.number') : null}>
                                {(id, described) => <Input id={id} aria-describedby={described} inputMode='numeric' value={modId} maxLength={12} onChange={(event) => setModId(event.target.value)} />}
                            </Field>
                            <Field label={t('maps.name')} help={t('maps.name_help')} wrong={tried && badName ? t('stops.map_name') : null}>
                                {(id, described) => <Input id={id} aria-describedby={described} value={modName} maxLength={64} dir='ltr' onChange={(event) => setModName(event.target.value)} />}
                            </Field>
                        </div>
                    )}
                    {data.may && (
                        <div className='arktl-acts'>
                            <Button
                                disabled={!changes}
                                onClick={() => {
                                    setTried(true);
                                    if (badId || badName) return toWrong();
                                    act.reset();
                                    setAsking(true);
                                }}
                            >
                                {t('maps.choose')}
                            </Button>
                        </div>
                    )}
                </div>
            </Card>
            <Apply open={asking} title={t('maps.confirm', { name: title })} go={t('maps.change')} running={data.state !== 'offline'} later pending={act.isPending} error={act.error} onClose={() => setAsking(false)} onGo={(restart) => act.mutate(restart)}>
                <p>{t(`maps.keeps_${data.edition}`)}</p>
            </Apply>
        </div>
    );
}
