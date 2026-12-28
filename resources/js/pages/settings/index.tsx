import { brand } from '@/lib/brand';
import { Head, usePage } from '@inertiajs/react';
import { IdCard, LockKeyhole, LogOut, Smartphone } from 'lucide-react';
import AppearanceToggleTab from '@/components/appearance-tabs';
import DeleteUser from '@/components/delete-user';
import { AvatarPicker } from '@/components/settings/avatar-picker';
import { RemindersSettings } from '@/components/settings/reminders-row';
import {
    SettingsCard,
    SettingsGroup,
    SettingsRow,
} from '@/components/settings/settings-list';
import { isStandalone } from '@/lib/pwa';
import { install, logout } from '@/routes';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

/**
 * Perfil: foto, conta, avisos e aparência.
 */
export default function Account() {
    const { auth } = usePage().props;
    const user = auth.user!;

    return (
        <>
            <Head title="Perfil" />

            <h1 className="font-serif text-3xl font-medium tracking-tight">
                Perfil
            </h1>

            <div className="mt-5 flex items-center gap-4">
                <AvatarPicker name={user.name} src={user.avatar_url} />
                <div className="min-w-0">
                    <p className="truncate text-xl font-semibold">
                        {user.name}
                    </p>
                    {user.email && (
                        <p className="truncate text-muted-foreground">
                            {user.email}
                        </p>
                    )}
                </div>
            </div>

            <div className="mt-8 space-y-8">
                <SettingsGroup title="Conta">
                    <SettingsCard>
                        <SettingsRow
                            href={editProfile.url()}
                            icon={<IdCard />}
                            title="Meus dados"
                            description="Nome e e-mail"
                        />
                        <SettingsRow
                            href={editSecurity.url()}
                            icon={<LockKeyhole />}
                            title={
                                user.has_password
                                    ? 'Alterar senha'
                                    : 'Criar senha'
                            }
                            description={
                                user.has_password
                                    ? 'Você precisa da senha atual'
                                    : 'Hoje você entra pelo link de acesso'
                            }
                        />
                    </SettingsCard>
                </SettingsGroup>

                {/* Sem classe ativa, só o dono recebe avisos (comentário nas reflexões). */}
                {(user.is_owner || user.has_active_classroom) && (
                    <RemindersSettings />
                )}

                <SettingsGroup
                    title="Aparência"
                    description="Vale só neste aparelho."
                >
                    <AppearanceToggleTab />
                </SettingsGroup>

                <SettingsCard>
                    {!isStandalone() && (
                        <SettingsRow
                            href={install.url()}
                            icon={<Smartphone />}
                            title="Instalar o app"
                            description={`A ${brand.name} na tela inicial do celular`}
                        />
                    )}
                    <SettingsRow
                        href={logout.url()}
                        method="post"
                        icon={<LogOut />}
                        title="Sair"
                    />
                    <DeleteUser />
                </SettingsCard>
            </div>
        </>
    );
}
