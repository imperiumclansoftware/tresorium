# 0003 : une collection commune, trois rôles

**Contexte.** L'application sert un foyer, pas des inconnus : tout le monde cherche dans les mêmes étagères.

**Décision.** Les objets n'ont pas de propriétaire. Trois rôles : lecteur (consulte), gestionnaire (modifie la collection et les prêts), administrateur (comptes et clés des sources). Les droits dépendent du rôle, pas de l'objet : `#[IsGranted('ROLE_MANAGER')]` sur chaque écriture, sans Voter. `ApiSecurityTest::testReaderSeesEverythingButChangesNothing` parcourt toutes les routes d'écriture.

**Conséquences.** Prix, valeurs et noms des emprunteurs sont visibles de tous les membres. Des collections privées demanderaient un propriétaire, un Voter et un filtre dans `ItemRepository`.
