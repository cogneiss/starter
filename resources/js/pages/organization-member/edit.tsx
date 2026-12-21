import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { useMemo, type ComponentProps } from 'react';
import OrganizationMemberController from '@/actions/App/Http/Controllers/OrganizationMemberController';
import { useConfirm } from '@/components/confirm-dialog';
import {
    DataTable,
    dataTableColumns,
    type BulkAction,
} from '@/components/data-table';
import { DetailDrawer } from '@/components/detail-drawer';
import Heading from '@/components/heading';
import LeaveOrganization from '@/components/leave-organization';
import TransferOwnership from '@/components/transfer-ownership';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useInitials } from '@/hooks/use-initials';
import { type PatchPayload, usePendingPatch } from '@/hooks/use-pending-patch';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { useTranslate } from '@/lib/i18n';
import { create as invite } from '@/routes/organization-invitation';
import { index as invitations } from '@/routes/organization-invitation';
import { bulk, edit } from '@/routes/organization-member';
import type {
    BreadcrumbItem,
    OrganizationMember,
    TypedResourceList,
} from '@/types';

type Props = {
    members: TypedResourceList<OrganizationMember>;
    roles?: string[];
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Members',
        href: edit(),
    },
];

const helper = dataTableColumns<OrganizationMember>();

function MemberName({ member }: { member: OrganizationMember }) {
    const getInitials = useInitials();

    return (
        <span className="flex items-center gap-2">
            <Avatar className="size-6 rounded-full">
                {member.avatar_url !== null && (
                    <AvatarImage src={member.avatar_url} alt={member.name} />
                )}
                <AvatarFallback className="text-xs">
                    {getInitials(member.name)}
                </AvatarFallback>
            </Avatar>
            {member.name}
        </span>
    );
}

/**
 * Removing people is the one bulk action that cannot be walked back, so it is
 * the one marked destructive and the one the table asks about first.
 */
const bulkActions: BulkAction[] = [
    { value: 'suspend', label: 'Suspend', destructive: false },
    { value: 'reactivate', label: 'Reactivate', destructive: false },
    { value: 'remove', label: 'Remove', destructive: true },
];

/**
 * A plain function, not a component: the cell closes over the row actions'
 * inputs without defining a component during render.
 */
function memberColumns(
    roles: string[],
    pending: Record<string, string>,
    patch: ComponentProps<typeof MemberActions>['patch'],
    transferFrom: string | null,
) {
    return helper.columns([
        helper.accessor('name', {
            header: 'Name',
            meta: { sort: 'user.name' },
            cell: ({ row }) => <MemberName member={row.original} />,
        }),
        helper.accessor('email', {
            header: 'Email',
            meta: { sort: 'user.email' },
        }),
        helper.accessor('status', {
            header: 'Status',
            meta: { sort: 'status' },
        }),
        helper.display({
            id: 'actions',
            header: 'Actions',
            cell: ({ row }) => (
                <MemberActions
                    member={row.original}
                    roles={roles}
                    pendingRole={pending[row.original.id]}
                    patch={patch}
                    canTransfer={
                        transferFrom !== null &&
                        row.original.email !== transferFrom &&
                        row.original.status === 'active'
                    }
                />
            ),
        }),
    ]);
}

export default function Edit({ members, roles = [] }: Props) {
    // One patcher for the whole table: the pending values are keyed by member,
    // so two rows edited at once keep their own spinner and their own value.
    const { pending, patch } = usePendingPatch<string>();

    const { auth } = usePage().props;
    const own = members.rows.find((row) => row.email === auth.user?.email);
    // Only an owner sees the hand-over button; the server refuses anyone else.
    const transferFrom = own?.role === 'Owner' ? own.email : null;

    const columns = useMemo(
        () => memberColumns(roles, pending, patch, transferFrom),
        [roles, pending, patch, transferFrom],
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Members" />

            <h1 className="sr-only">Members</h1>

            <SettingsLayout>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title="Members"
                        description="Manage who belongs to this organization"
                    />

                    <div className="flex items-center gap-2">
                        <Button render={<Link href={invite()} />} size="sm">
                            Invite member
                        </Button>
                        <Button
                            render={<Link href={invitations()} />}
                            size="sm"
                            variant="outline"
                        >
                            Pending invitations
                        </Button>
                        <LeaveOrganization />
                    </div>

                    <DataTable<OrganizationMember>
                        list={members}
                        columns={columns}
                        only={['members']}
                        label="Members"
                        rowId={(member) => member.id}
                        emptyKey="organization-members"
                        exportable
                        saveable="organization-members"
                        bulk={{
                            actions: bulkActions,
                            submit: (action, ids, allMatching) =>
                                router.post(
                                    bulk(),
                                    { action, ids, allMatching },
                                    { preserveScroll: true },
                                ),
                        }}
                    />
                </div>

                <DetailDrawer />
            </SettingsLayout>
        </AppLayout>
    );
}

function MemberActions({
    member,
    roles,
    pendingRole,
    patch,
    canTransfer,
}: {
    member: OrganizationMember;
    roles: string[];
    pendingRole?: string;
    canTransfer: boolean;
    patch: (
        key: string,
        value: string,
        url: string,
        data: PatchPayload,
    ) => void;
}) {
    const t = useTranslate();
    const confirm = useConfirm();

    async function removeMember() {
        const confirmed = await confirm({
            title: t('member_remove.title'),
            description: t('member_remove.description'),
            confirmLabel: t('member_remove.confirm'),
            cancelLabel: t('member_remove.cancel'),
            intent: 'destructive',
        });

        if (confirmed) {
            router.delete(OrganizationMemberController.destroy.url(member.id), {
                preserveScroll: true,
            });
        }
    }

    return (
        <div
            className="flex items-center gap-2"
            data-test={`member-${member.id}`}
        >
            <Button
                render={
                    <Link
                        href={edit.url({ query: { peek: member.id } })}
                        preserveScroll
                        preserveState
                    />
                }
                size="sm"
                variant="outline"
                data-test={`peek-${member.id}`}
            >
                View
            </Button>

            <div className="flex items-center gap-2">
                <select
                    name="role"
                    data-test={`role-${member.id}`}
                    aria-label={`Role for ${member.email}`}
                    value={pendingRole ?? member.role ?? ''}
                    onChange={(event) =>
                        patch(
                            member.id,
                            event.target.value,
                            OrganizationMemberController.update.url(member.id),
                            { role: event.target.value },
                        )
                    }
                    className="h-9 rounded-md border border-input bg-background px-2 text-sm"
                >
                    {roles.map((role) => (
                        <option key={role} value={role}>
                            {role}
                        </option>
                    ))}
                </select>

                {pendingRole === undefined ? null : (
                    <Spinner data-test={`patching-${member.id}`} />
                )}
            </div>

            <Form
                {...OrganizationMemberController.update.form(member.id)}
                options={{ preserveScroll: true }}
            >
                {({ processing }) => (
                    <>
                        <input
                            type="hidden"
                            name="status"
                            value={
                                member.status === 'active'
                                    ? 'suspended'
                                    : 'active'
                            }
                        />

                        <Button
                            type="submit"
                            size="sm"
                            variant="outline"
                            disabled={processing}
                        >
                            {member.status === 'active'
                                ? 'Suspend'
                                : 'Reactivate'}
                        </Button>
                    </>
                )}
            </Form>

            {canTransfer ? (
                <TransferOwnership
                    membershipId={member.id}
                    name={member.name}
                />
            ) : null}

            <Button
                type="button"
                size="sm"
                variant="destructive"
                data-test={`remove-${member.id}`}
                onClick={() => void removeMember()}
            >
                {t('member_remove.button')}
            </Button>
        </div>
    );
}
