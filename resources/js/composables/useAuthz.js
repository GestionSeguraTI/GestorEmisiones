import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

export function useAuthz() {
  const page = usePage();

  const roles = computed(() => page.props.auth?.roles ?? []);
  const permissions = computed(() => page.props.auth?.permissions ?? []);

  const hasRole = (name) => roles.value.includes(name);
  const can = (perm) => permissions.value.includes(perm);

  return { roles, permissions, hasRole, can };
}
