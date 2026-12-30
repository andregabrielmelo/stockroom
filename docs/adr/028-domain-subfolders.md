# 028. Subfolders by kind under `domain/<feature>/`

Status: Accepted (2026-12-30). Supersedes the flat-folder part of [026](026-domain-folder.md).

## Context

[026](026-domain-folder.md) put each feature's code in one flat folder: models, query classes, enums, services with their interfaces, and exceptions side by side. With soft delete ([027](027-soft-delete-behaviors.md)) each feature gained query classes, and `users/` and `workspaces/` now hold nine and seven files of five kinds. To find a feature's models or its services you have to read every file name. `core/` is already organized by kind (`behaviors/`, `db/`, `rest/`...), so the two layers were organized differently.

## Decision

- Each `domain/<feature>/` folder is split by kind, and the namespace follows the folder (`app\domain\orders\models\Order`):
  - `models/`: Active Record classes, including the `WorkspaceRecord` base;
  - `queries/`: their query classes;
  - `services/`: a service, its interface next to it, and the value objects it returns (`RecordedMovement`);
  - `enums/`, `exceptions/`;
  - `components/`: application components (`CurrentWorkspace`).
- A feature has only the folders it needs.
- Gii takes both namespaces: `./yii gii/model --ns='app\domain\<feature>\models' --queryNs='app\domain\<feature>\queries'`.
- Everything else in 026 still holds:
  - `core/` is the framework layer;
  - features are the same five, with the same names in `domain/` and `modules/v1/`;
  - dependencies go one way;
  - services are bound by their interface in `config/common.php`.

## Consequences

- A feature's folder lists its parts by kind, as `core/` and `modules/v1/<feature>/` (`controllers/`, `requests/`, `searches/`) already do.
- Classes of one feature in different kinds import each other (`Order` imports `enums\OrderStatus`). That is more `use` lines than the flat folder needed.
- Every domain class changed namespace once. The API, the JSON and the database don't change. The tools take `domain/` recursively, so their configuration doesn't change.
