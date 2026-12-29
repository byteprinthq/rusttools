import './styles.css';
import { definePterodactylExtension, http } from '@pterodactyl/sdk';
import { useSuspenseQuery } from '@tanstack/react-query';
import { hereQuery } from './here';
import { useOpen, useSaid } from './plans';
import { named } from './named';

export default definePterodactylExtension({
    setup({ screens }) {
        screens.register('main', named(() => import('./Page')), {
            visible: function useVisible({ server }) {
                // Where Plans has closed the page, its own question would be refused: it is not asked.
                const open = useOpen('rusttools', server);
                const uuid = server?.attributes.uuid;
                const said = useSaid<{ fits: boolean }>('rusttools', uuid);
                // Only the panel knows which eggs the owner chose. Mostly it has said so with the server; if not it is asked, and this entry and page wait.
                const { data } = useSuspenseQuery(
                    hereQuery(open && !said ? uuid : undefined, async () => (await http.get<{ fits: boolean }>(`/api/client/servers/${uuid}/extensions/rusttools/here`)).data)
                );
                return open && (said ?? data).fits;
            },
        });
    },
});
