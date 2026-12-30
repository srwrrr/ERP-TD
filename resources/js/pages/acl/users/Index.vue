<script setup lang="ts">
import DataTable from '@/components/app/DataTable.vue';
import FormField from '@/components/app/FormField.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import Pagination from '@/components/app/Pagination.vue';
import SelectInput from '@/components/app/SelectInput.vue';
import StatusBadge from '@/components/app/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useCan } from '@/composables/useCan';
import { useFilters } from '@/composables/useFilters';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateTime } from '@/lib/format';
import type { BreadcrumbItem, Paginated, SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { Pencil, Plus, ShieldCheck, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

interface Row {
    id: number;
    name: string;
    email: string;
    status: string;
    role_id: number | null;
    role: string | null;
    has_full_access: boolean;
    branch_ids: number[];
    branches: string[];
    last_login_at: string | null;
    two_factor: boolean;
}

const props = defineProps<{
    users: Paginated<Row>;
    roles: { id: number; name: string }[];
    branches: { id: number; name: string }[];
    filters: { search?: string; role_id?: string; status?: string };
}>();

const can = useCan();
const me = usePage<SharedData>().props.auth.user;
const breadcrumbs: BreadcrumbItem[] = [
    { title: 'ACL', href: '/modules/acl/role-management' },
    { title: 'User Management', href: '/modules/acl/user-management' },
];

const filters = useFilters(
    { search: props.filters.search ?? '', role_id: props.filters.role_id ?? '', status: props.filters.status ?? '' },
    route('acl.users.index'),
);

const open = ref(false);
const editing = ref<Row | null>(null);
const form = useForm({
    name: '',
    email: '',
    password: '',
    role_id: '' as string | number,
    status: 'active',
    has_full_access: false as boolean,
    branch_ids: [] as number[],
});

function openCreate() {
    editing.value = null;
    form.reset();
    form.clearErrors();
    open.value = true;
}

function openEdit(u: Row) {
    editing.value = u;
    form.clearErrors();
    form.name = u.name;
    form.email = u.email;
    form.password = '';
    form.role_id = u.role_id ?? '';
    form.status = u.status;
    form.has_full_access = u.has_full_access;
    form.branch_ids = [...u.branch_ids];
    open.value = true;
}

function submit() {
    const opts = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) form.put(route('acl.users.update', editing.value.id), opts);
    else form.post(route('acl.users.store'), opts);
}

function remove(u: Row) {
    if (confirm(`Delete user ${u.email}?`)) router.delete(route('acl.users.destroy', u.id), { preserveScroll: true });
}

function toggleBranch(id: number, on: boolean) {
    form.branch_ids = on ? [...new Set([...form.branch_ids, id])] : form.branch_ids.filter((b) => b !== id);
}
</script>

<template>
    <Head title="User Management" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-1 flex-col gap-5 p-4">
            <PageHeader title="User Management" description="Create accounts, assign a role and the branches a user can work in.">
                <Button v-if="can('acl.user-management.create')" @click="openCreate"><Plus /> Add user</Button>
            </PageHeader>

            <div class="flex flex-wrap gap-2">
                <Input v-model="filters.search" placeholder="Search name or email…" class="max-w-xs" />
                <SelectInput v-model="filters.role_id" class="w-48">
                    <option value="">All roles</option>
                    <option v-for="r in roles" :key="r.id" :value="r.id">{{ r.name }}</option>
                </SelectInput>
                <SelectInput v-model="filters.status" class="w-40">
                    <option value="">Any status</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </SelectInput>
            </div>

            <DataTable :empty="!users.data.length" empty-text="No users found.">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Role</th>
                        <th>Branches</th>
                        <th>Status</th>
                        <th>2FA</th>
                        <th>Last login</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="u in users.data" :key="u.id">
                        <td>
                            <div class="flex items-center gap-1.5 font-medium">
                                {{ u.name }}
                                <ShieldCheck v-if="u.has_full_access" class="size-4 text-amber-500" title="Full access" />
                            </div>
                            <div class="text-xs text-muted-foreground">{{ u.email }}</div>
                        </td>
                        <td>{{ u.role ?? '—' }}</td>
                        <td class="max-w-48 truncate">{{ u.branches.join(', ') || '—' }}</td>
                        <td><StatusBadge :value="u.status" /></td>
                        <td>{{ u.two_factor ? 'On' : 'Off' }}</td>
                        <td class="whitespace-nowrap text-muted-foreground">{{ formatDateTime(u.last_login_at) }}</td>
                        <td class="text-right">
                            <div class="flex justify-end gap-1">
                                <Button v-if="can('acl.user-management.update')" variant="ghost" size="icon" @click="openEdit(u)"><Pencil /></Button>
                                <Button
                                    v-if="can('acl.user-management.delete') && u.id !== me.id"
                                    variant="ghost"
                                    size="icon"
                                    class="text-destructive"
                                    @click="remove(u)"
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </DataTable>

            <Pagination :paginator="users" />
        </div>

        <Dialog v-model:open="open">
            <DialogContent class="max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ editing ? 'Edit user' : 'Add user' }}</DialogTitle>
                    <DialogDescription>{{
                        editing ? 'Leave the password empty to keep it unchanged.' : 'The user can sign in right away.'
                    }}</DialogDescription>
                </DialogHeader>
                <form class="grid gap-3" @submit.prevent="submit">
                    <FormField label="Name" :error="form.errors.name" required><Input v-model="form.name" /></FormField>
                    <FormField label="Email" :error="form.errors.email" required><Input v-model="form.email" type="email" /></FormField>
                    <FormField label="Password" :error="form.errors.password" :required="!editing" hint="At least 8 characters.">
                        <Input v-model="form.password" type="password" autocomplete="new-password" />
                    </FormField>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <FormField label="Role" :error="form.errors.role_id" required>
                            <SelectInput v-model="form.role_id">
                                <option value="" disabled>Select role</option>
                                <option v-for="r in roles" :key="r.id" :value="r.id">{{ r.name }}</option>
                            </SelectInput>
                        </FormField>
                        <FormField label="Status" :error="form.errors.status">
                            <SelectInput v-model="form.status">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </SelectInput>
                        </FormField>
                    </div>
                    <div class="grid gap-1.5 text-sm">
                        <span class="font-medium">Branches</span>
                        <div class="flex flex-wrap gap-3">
                            <label v-for="b in branches" :key="b.id" class="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    class="size-4 rounded border-input"
                                    :checked="form.branch_ids.includes(b.id)"
                                    @change="toggleBranch(b.id, ($event.target as HTMLInputElement).checked)"
                                />
                                {{ b.name }}
                            </label>
                        </div>
                    </div>
                    <label v-if="me.has_full_access" class="flex items-center gap-2 text-sm">
                        <input v-model="form.has_full_access" type="checkbox" class="size-4 rounded border-input" />
                        Full access (bypasses role permissions and branch limits)
                    </label>
                    <DialogFooter>
                        <Button type="button" variant="outline" @click="open = false">Cancel</Button>
                        <Button type="submit" :disabled="form.processing">{{ editing ? 'Save changes' : 'Create user' }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
