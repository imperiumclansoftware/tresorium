import { Role } from './models';

export const ROLES: readonly { value: Role; label: string }[] = [
  { value: 'reader', label: 'Lecteur' },
  { value: 'manager', label: 'Gestionnaire' },
  { value: 'admin', label: 'Administrateur' },
];
