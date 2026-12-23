# 🧪 Testes Automatizados

Unlocker inclui **225 casos de teste PHPUnit** e uma suíte Behat com **27 cenários**, executados
em todo push de CI na matriz completa (Moodle 4.5 → 5.x, PostgreSQL e MariaDB).

### PHPUnit — Testes Unitários e de Integração

| Arquivo de teste | Casos | O que é coberto |
|-------------------|------:|------------------|
| `ai/assistant_test.php` | 21 | A classe do assistente pode ser construída a partir do conjunto de condições de um curso real sem erro; o valor de uma restrição por campo de perfil nunca chega ao prompt enviado à IA (só um marcador); a prévia mantém só as mudanças que cada tipo de restrição permite, então um novo valor de perfil proposto pela IA nunca é mostrado nem aplicado; a resposta da IA é lida com ou sem bloco de código, mudanças inválidas são ignoradas e uma resposta que não é JSON é recusada; e a data que a IA escreve é lida no fuso do professor, recusando o que não for exatamente `AAAA-MM-DD[ HH:MM[:SS]]` (11 casos de data set); e a prévia mostra o nome do grupo, item de nota ou atividade a que uma restrição se refere, em vez do id, e mostra uma data "a partir de" como "a partir de"; os nomes de atividade e seção chegam à prévia como texto puro, e cada mudança leva a impressão digital da restrição de que foi montada, e o template da tabela da prévia escapa esses nomes uma única vez; a prévia mostra os rótulos e valores que o formulário do relatório mostra (o estado de conclusão esperado, o operador de perfil, um limite de nota removido), e não as chaves e códigos gravados, e uma condição de perfil pelo rótulo do campo. Uma atividade que o papel do usuário não permite editar não é enviada à IA, e uma mudança nela sai da prévia. A chamada ao provedor de IA em si é verificada à mão contra um provedor real, não mockada aqui; um valor de tipo inesperado na resposta é deixado de fora, sem avisos |
| `ai/service_test.php` | 2 | A opção "Permitir ferramentas de IA para este curso" (Moodle 5.1+; pulado no 4.5): ela desliga a IA no curso e nas atividades dele, e em nenhum outro curso, e um curso com ela desligada não recebe o assistente e não envia nada a fonte nenhuma, o AI Hub incluído (o hub é trocado por um cliente de teste que conta os pedidos) |
| `external/ai_apply_test.php` | 9 | O web service que aplica as mudanças da IA: o valor guardado de uma restrição de perfil nunca é sobrescrito; valores de texto (a direção de uma data, o operador de perfil) são gravados como texto; campos que o tipo de restrição não tem são ignorados e os campos dele não podem ser removidos; e várias mudanças na mesma atividade num único pedido são todas aplicadas, com índices que se referem às restrições como estavam; e mudanças que quebrariam uma restrição (grupo de outro curso, operador de perfil que exigiria o valor escondido, faixa de nota invertida) não são gravadas, enquanto uma mudança válida no mesmo pedido é; e uma mudança é recusada, sem aplicar nada, quando a restrição no índice dela já não é a da prévia ou a mudança não traz impressão digital, então aplicar a mesma exclusão duas vezes remove uma restrição, não duas; e uma mudança numa atividade que o papel do usuário não permite editar (ou numa seção, sem o direito de editar o curso) não aplica nada, nem as outras mudanças do pedido; e uma alteração prevista antes de a atividade ser excluída é descartada enquanto a exclusão espera o cron |
| `external/ai_chat_test.php` | 1 | O web service que recebe a mensagem do professor a aceita, e devolve o resumo da IA e a prévia, com "<" no texto |
| `form/conditions_form_test.php` | 39 | O formulário do relatório: cada select de atividade vai só com a opção selecionada e a página leva cada lista uma vez, na ordem do curso; uma atividade enviada fora das opções exibidas ainda é aceita; os valores guardados aparecem como padrão e o seletor de data oferece só os anos em volta das datas do curso; os selects de operador indicam os campos que a página esconde enquanto não se aplicam (as caixas "mostrar", o valor de perfil com "está vazio"); uma atividade que deixou de rastrear conclusão mantém a própria opção; e um valor guardado que as listas não oferecem ("atividade anterior" de uma condição de conclusão, item de nota, grupo, agrupamento, campo de perfil personalizado, item do PlayerHUD ou classe do PlayerHUD apagado, cada um com o rótulo do que é) mantém a própria opção, selecionada, e enviar o formulário como exibido devolve o mesmo valor (7 casos de data set); e a faixa de nota é conferida como no formulário de condição de nota do core, de 0 a 100, com o mínimo menor que o máximo e a vírgula decimal lida como tal (9 casos de data set); e os nomes chegam à página escapados uma única vez, com o atributo de busca guardando o nome em texto puro e em minúsculas, maiúsculas acentuadas incluídas (2 casos de data set, um para cada valor de `formatstringstriptags`); quem só pode ver o relatório recebe as restrições como texto e caixas desabilitadas, sem botão de salvar, caixas de remoção nem as listas de opções; e nenhum select de conclusão oferece a própria atividade, enquanto uma condição gravada sobre a conclusão da própria atividade mantém a sua opção e é recusada ao salvar, a menos que seja removida; e um operador de perfil que compara valor é recusado com valor vazio ou só com espaços, como recusa o formulário da condição de perfil do core (8 casos de data set); e um envio identifica as entradas que mudaram depois que a página foi montada, para que o relatório as deixe como estão em vez de gravar por cima delas os valores antigos da página; e uma atividade que o papel do usuário não permite editar aparece congelada, com um aviso e sem opção de remover, e não envia valores nem quando eles são forjados; um select de nota oferece o total do curso mas não o item de nota da própria atividade (deixado de fora da lista compartilhada também), e uma condição gravada sobre esse item aparece como a própria atividade e é recusada ao salvar |
| `local/ai_policy_test.php` | 4 | A conferência da política de uso de IA: quem não aceitou é recusado e passa depois de aceitar; um pedido sem usuário por trás passa; o aceite de um usuário não vale para outro; e o serviço de IA não envia nada para quem não aceitou |
| `local/ai_updates_test.php` | 44 | Validação das mudanças propostas pela IA por tipo de restrição (41 casos de data set): campos inteiros, numéricos-ou-nulos e de lista fixa; "from"/"until" convertidos na direção de data guardada; valores fora do intervalo, fracionários, booleanos e não numéricos descartados; ids que não são itens do curso (grupo, agrupamento, item de nota, atividade, item e classe PlayerHUD) descartados, assim como uma atividade que dependa da própria conclusão; o operador de perfil não troca entre comparar um valor e checar se está vazio; a faixa de nota fica entre 0 e 100 com o mínimo menor que o máximo, considerando os limites já guardados; campos PlayerHUD de outro subtipo descartados; valor e campo de perfil nunca alteráveis; grupos aninhados e restrições de outros plugins não editáveis. O validador montado para um curso conhece os itens daquele curso pelo nome, e os de nenhum outro, e descarta uma condição de nota levada para um dos itens de nota da própria atividade restrita |
| `local/condition_writer_test.php` | 53 | A lógica pura de análise e reescrita por trás de toda edição inline e remoção em massa: JSON malformado/vazio/sem a chave `c` permanece intocado; atualizações de campo (data, grupo, nota mín/máx, operador/valor de perfil), desabilitação de campo via valor `null`, remoção de condição única/do meio/de todas com reindexação; atualização e remoção combinadas em uma única chamada; o `opchange` com os quatro operadores (`&`/`|`/`!&`/`!|`), incluindo casos de no-op e preservação do valor existente; alternância de `showc` por condição e reindexação após remoção; a flag global `showchange` e sua interação com o `showc` por condição; as transições de operador AND→OR e OR→AND alternando corretamente entre os mecanismos de visibilidade `show` global e `showc` por condição; e o caminho completo de persistência em BD via `save_module_conditions()`/`save_section_conditions()` — escrita de campo/`op`/`showc`/`show` global, isolamento entre cursos (um ID de atividade ou seção de outro curso é ignorado silenciosamente), e atualizações independentes em lote em várias atividades numa única chamada; e os eventos `course_module_updated`/`course_section_updated` disparados para cada atividade ou seção cujas restrições mudaram (e nenhum para uma que ficou igual), como faz a edição pelo próprio Moodle; e a atividade e a seção de uma subseção mantêm as mesmas restrições, qualquer que seja a salva, com as seções gravadas pela API de seção do formato do curso; e uma restrição gravada pelo próprio formulário do Moodle (letras acentuadas e barras sem escape, limite de nota inteiro) salva de volta com os valores que já tem não conta como mudança, mantém o texto gravado e não dispara evento, enquanto um valor de perfil continua comparado como texto |
| `local/conditions_test.php` | 49 | Leitura e formatação dos dados de restrição para o relatório: entrada vazia/malformada/sem a chave `c` não retorna condições (6 variantes de data set); cada tipo de condição suportado é analisado preservando seu índice original no array e mantendo todos os campos brutos em `data`; grupos aninhados AND/OR são retornados como o tipo distinto `nested` em vez de expandidos; o `showc` por condição é lido com seu padrão `true` quando ausente; as buscas de `groups`/`groupings`/campos de perfil retornam mapas id→nome escopados ao curso que nunca vazam grupos de outro curso; geração da lista de seções do painel de filtros com números sequenciais; descoberta de condições em nível de módulo e de seção (curso vazio, restrição única, múltiplas restrições, e deduplicação de tipos para o menu de filtro); e descoberta de atividades com rastreamento de conclusão, excluindo módulos com rastreamento desabilitado; e toda lista do curso (grupos, agrupamentos, atividades, itens de nota, seções, campos de perfil personalizados) guarda texto puro, com filtros como o multilang aplicados (2 casos de data set, um para cada valor de `formatstringstriptags`); e as restrições de uma subseção aparecem uma vez só, na entrada da atividade; uma seção sem nome mostra o nome padrão do formato do curso (as datas de uma seção semanal); um tipo de restrição sem rótulo no relatório aparece pelo nome do seu plugin de restrição, e não pelo nome interno (o caso de terceiros é pulado onde nenhum plugin assim está instalado); e um item de nota cuja atividade sumiu leva o nome do tipo de módulo; e cada entrada diz se o core deixa o usuário editá-la (`moodle/course:manageactivities` no módulo, `moodle/course:update` numa seção); os itens de nota são os que o formulário de restrição do core oferece (totais do curso e de categoria e a nota de avaliação do workshop incluídos, uma atividade em exclusão de fora), e os itens de nota de cada atividade ficam ligados a ela; todo item do PlayerHUD é listado, como o formulário da availability_playerhud lista, com o item desativado marcado como tal, lido só pela API do bloco: um bloco anterior ao `get_enabled_names()` não marca nada e um anterior à API não lista nada (pulado onde o block_playerhud não está instalado); um campo de perfil que o core não avalia e uma atividade em exclusão não são listados |
| `privacy/provider_test.php` | 3 | Privacy API: a classe implementa a interface `null_provider` do Moodle, e `get_reason()` retorna uma chave de string de idioma não vazia que de fato resolve via `get_string()` |
| **Total** | **225** | |

```bash
vendor/bin/phpunit --testsuite report_unlocker
```

**Cobertura de linhas por arquivo** (`moodle-coverage`, PHPUnit + Xdebug, 07/12/2026). Os números
contam toda linha que a suíte executa, não só o que o `@covers` de cada teste nomeia:

| Arquivo | Cobertura de linhas | Métodos executados |
|---------|:--------------------:|:------------------:|
| `local\ai_updates` | 100% (66/66) | 6/6 |
| `local\text` | 100% (2/2) | 1/1 |
| `privacy\provider` | 100% (1/1) | 1/1 |
| `local\condition_writer` | 99% (121/122) | 3/4\* |
| `local\conditions` | 97% (199/205) | 13/18 |
| `external\ai_apply` | 85% (95/112) | 2/5\* |
| `form\conditions_form` | 81% (506/626) | 15/19 |
| `local\ai_policy` | 80% (4/5) | 1/2 |
| `ai\assistant` | 70% (270/385) | 6/15 |
| `ai\service` | 30% (18/60) | 0/5 |
| `external\ai_chat` | 0% (0/51) | 0/3 |
| `lib.php` | 0% (0/10) | 0/1 |
| `db/upgrade.php` | 0% (0/1) | 0/1 |
| **Total (13 arquivos)** | **77,9% (1282/1646)** | |

\* Um método só conta quando todas as suas linhas rodam; um método com um único ramo sem teste
não é contado, mesmo com a maior parte das linhas executada.

O total é puxado para baixo pelo código que precisa de navegador ou de um provedor de IA. O
formulário do relatório (`form\conditions_form`) tem teste unitário dos valores padrão, da faixa
de anos e das listas de opções, enquanto a renderização por tipo, a entrada no menu do curso
(`lib.php`) e a própria página (`index.php`, que o PHPUnit não mede) são exercitadas pela suíte
Behat. A chamada
ao provedor de IA (`ai\service`, `external\ai_chat` e `ai\assistant::process()`) não tem teste
automatizado: é verificada à mão contra um provedor real. Só a opção "Permitir ferramentas de IA
para este curso" é testada ali, com o AI Hub trocado por um cliente de teste. Tudo em volta dessa chamada tem teste
unitário: o prompt (incluindo o valor de perfil oculto), a leitura da resposta da IA e das
datas, a prévia, a validação das mudanças por tipo e o web service que as aplica.

### Behat — Testes de Aceitação

O PHPUnit cobre a lógica de negócio do plugin; estes cenários exercitam a interface renderizada
de ponta a ponta — coisas que um teste unitário não enxerga, como o painel de filtros, os
formulários de edição inline e o modal de confirmação de remoção em massa.

| Feature file | Cenários | O que é coberto |
|---------------|---------:|------------------|
| `access.feature` | 3 | Visibilidade do link de navegação por papel; a capacidade `report/unlocker:view` controla o acesso ao próprio relatório |
| `display.feature` | 5 | Mensagem de curso vazio; listagem de atividades com condições de data renderizadas como texto legível; presença dos controles de filtro na página |
| `edit.feature` | 4 | Salvar sem alterações é um no-op; remoção de condição individual e seletiva entre várias atividades; condições em nível de seção são editáveis da mesma forma que as de módulo |
| `filters.feature` | 8 | Filtros de seção, tipo de restrição e busca por nome funcionam individualmente e combinados; mensagem sem resultados; o controle Limpar filtros reseta todos os filtros de uma vez |
| `remove_all.feature` | 7 | O modal de confirmação de remoção em massa mostra a contagem correta de condições para o filtro ativo; confirmar remove apenas o conjunto filtrado; cancelar preserva todas as condições; restrições que o professor não pode alterar ficam fora da contagem e são mantidas, e um aviso substitui o modal quando nenhuma pode ser removida |
| **Total** | **27** | |

```bash
php admin/tool/behat/cli/init.php
vendor/bin/behat --tags=@report_unlocker --profile=chrome
```
