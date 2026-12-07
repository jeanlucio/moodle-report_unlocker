# 🔐 Segurança e Privacidade

* **Controle de acesso baseado em capacidades:** Apenas usuários com a capacidade
  `report/unlocker:view` podem acessar o relatório. Alterar restrições exige também
  `report/unlocker:editconditions`; quem não tem essa permissão (por padrão, o professor sem
  edição) vê as restrições como texto, só para leitura.
* **Mesmos direitos da edição no Moodle:** O relatório nunca deixa alterar o que o próprio Moodle não deixaria. As restrições de uma atividade só podem ser alteradas por quem pode editar essa atividade (`moodle/course:manageactivities` na atividade), e as de uma seção por quem pode editar o curso (`moodle/course:update`). O resto aparece só para leitura, não é enviado ao assistente de IA e é recusado se um pedido tentar alterá-lo, então uma sobrescrita de permissão feita numa única atividade é respeitada.
* **Verificação de chave de sessão:** Todas as modificações (editar, excluir) exigem uma chave
  de sessão válida.
* **Sem sobrescrever mudanças:** Se as restrições de uma atividade ou seção mudarem depois que a página do relatório foi aberta (outra aba, outro professor, o assistente de IA), salvar a página as deixa como estão e as cita, em vez de gravar por cima delas os valores antigos da página.
* **Validação no servidor:** As mudanças de restrição são validadas com base no contexto do
  curso.
* **Auditoria amigável:** Sem exclusões em massa sem confirmação explícita do usuário. Toda
  atividade ou seção cujas restrições mudam fica registrada nos logs do curso
  (`course_module_updated`, `course_section_updated`), com quem mudou e quando, como na edição
  pelo próprio Moodle.
* **Privacidade:** Este plugin não armazena dados pessoais de usuários por conta própria.
  Implementa a Privacy API do Moodle (`null_provider`). A conformidade com a LGPD/GDPR cabe à
  instituição que opera o site; o papel do plugin é descrever com exatidão o que faz com os
  dados.

### 🤖 Assistente IA

O assistente IA opcional só é ativado quando o `core_ai` do próprio Moodle (4.5+) ou o plugin
[AI Hub](https://moodle.org/plugins/local_aihub) está configurado com uma chave de provedor.
Antes do primeiro pedido, o professor precisa aceitar a política de uso de IA do site (o
diálogo do próprio Moodle), e o servidor recusa pedidos de quem não aceitou. Um curso (ou
atividade) com a opção "Permitir ferramentas de IA para este curso" desligada (Moodle 5.1+) não recebe o
assistente, e o servidor não envia nada dele a fonte nenhuma, o AI Hub incluído.

O que é enviado ao provedor de IA: o pedido do professor e as restrições do curso — nomes de
atividades e seções, e a configuração de cada restrição (datas, IDs de grupo e agrupamento,
limites de nota, requisitos de conclusão, configurações do PlayerHUD). O valor de uma
restrição por campo de perfil (por exemplo, um e-mail ou número de identificação em "Número de
identificação é 2024123") nunca é enviado: a IA vê um marcador, não consegue mudar esse valor, e
o valor guardado é sempre mantido. O painel do assistente avisa o professor do que é enviado.
Ele gera uma prévia e não aplica nada sem confirmação explícita. A resposta da IA é tratada
como não confiável: cada mudança proposta é conferida no servidor, antes da prévia e de novo
antes de ser gravada. Os ids precisam ser itens do curso, uma atividade não pode passar a depender
da própria conclusão nem de uma nota nela mesma, a faixa de nota precisa ficar entre 0 e 100 com o
mínimo menor que o máximo, e uma mudança que deixaria a restrição ilegível para o
Moodle é descartada. Se as restrições mudaram depois da prévia, nada é aplicado e o professor
é convidado a pedir ao assistente de novo.

O plugin não chama o provedor de IA diretamente: o pedido passa pelo `core_ai` ou pela Central
de IA (AI Hub), cujas declarações na Privacy API cobrem o destino externo e o registro dos
pedidos.
