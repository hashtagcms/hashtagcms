# Code generator templates

The `.ms` files here are the templates the console generators fill in. They are part of the package, not an app
folder:

| Template | Used by |
|---|---|
| `cmsmodule/controller/index.ms` | `cms:controller` |
| `cmsmodule/model/index.ms` | `cms:model` |
| `cmsmodule/validator/validator.ms` | `cms:validator` |
| `cmsmodule/views/addedit.ms` | `cms:controller` (the add/edit view) |
| `cmsmodule/fe/login.ms`, `register.ms` | `cms:auth` (frontend login and register controllers) |

See [docs/22-console-commands.md](../docs/22-console-commands.md).
