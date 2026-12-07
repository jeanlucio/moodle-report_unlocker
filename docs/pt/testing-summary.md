# 🧪 Testes Automatizados

Unlocker inclui **212 casos de teste PHPUnit** e uma suíte Behat com **25 cenários**, executados
em todo push de CI na matriz completa (Moodle 4.5 → 5.x, PostgreSQL e MariaDB).

### PHPUnit — Testes Unitários e de Integração

| Arquivo de teste | Casos |
|-------------------|------:|
| `tests/ai/assistant_test.php` | 20 |
| `tests/ai/service_test.php` | 2 |
| `tests/external/ai_apply_test.php` | 8 |
| `tests/form/conditions_form_test.php` | 39 |
| `tests/local/ai_policy_test.php` | 4 |
| `tests/local/ai_updates_test.php` | 44 |
| `tests/local/condition_writer_test.php` | 47 |
| `tests/local/conditions_test.php` | 45 |
| `tests/privacy/provider_test.php` | 3 |
| **Total** | **212** |

```bash
vendor/bin/phpunit --testsuite report_unlocker
```

A **cobertura de linhas** (`moodle-coverage`, PHPUnit + Xdebug) é de 71,4% no total e
intencionalmente desigual: as classes que leem, validam e gravam restrições ficam entre 84% e
100%, enquanto o formulário e a página do relatório são exercitados pelo Behat e a chamada ao
provedor de IA é verificada à mão. Veja o detalhamento completo para os números por arquivo.

### Behat — Testes de Aceitação

| Feature file | Cenários |
|--------------|---------:|
| `access.feature` | 3 |
| `display.feature` | 5 |
| `edit.feature` | 4 |
| `filters.feature` | 8 |
| `remove_all.feature` | 5 |
| **Total** | **25** |

```bash
php admin/tool/behat/cli/init.php
vendor/bin/behat --tags=@report_unlocker --profile=chrome
```

[Detalhamento completo teste a teste e tabela de cobertura →]({{ '/testing-pt.html' | relative_url }})
