<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Strings in Brazilian Portuguese for report_unlocker.
 *
 * @package    report_unlocker
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['activitynotfound'] = 'Atividade não encontrada (#{$a})';
$string['ai_action_delete'] = 'Remover';
$string['ai_action_update'] = 'Atualizar';
$string['ai_assistant'] = 'Assistente IA';
$string['ai_changes_outdated'] = 'As restrições mudaram depois desta prévia, então nada foi aplicado. Peça ao assistente de novo.';
$string['ai_col_action'] = 'Ação';
$string['ai_col_activity'] = 'Atividade / Seção';
$string['ai_col_condition'] = 'Condição atual';
$string['ai_col_condtype'] = 'Tipo';
$string['ai_col_newvalue'] = 'Novo valor';
$string['ai_col_section'] = 'Seção';
$string['ai_confirm'] = 'Aplicar mudanças';
$string['ai_disabledincourse'] = 'As ferramentas de IA estão desativadas neste curso.';
$string['ai_empty_message'] = 'Digite uma mensagem antes de enviar.';
$string['ai_input_placeholder'] = 'Descreva as mudanças que deseja fazer nas restrições...';
$string['ai_invalid_changes'] = 'Dados de mudança inválidos recebidos.';
$string['ai_labelvalue'] = '{$a->label}: {$a->value}';
$string['ai_modal_title'] = 'Assistente IA de Restrições';
$string['ai_no_changes'] = 'A IA não identificou nenhuma mudança a propor.';
$string['ai_no_conditions'] = 'Este curso não possui restrições para gerenciar.';
$string['ai_parse_failed'] = 'A resposta da IA não pôde ser interpretada. Tente novamente.';
$string['ai_policy_notrecorded'] = 'Não foi possível confirmar o seu aceite da política de uso de IA. Tente novamente.';
$string['ai_preview_title'] = 'Mudanças propostas';
$string['ai_privacy_notice'] = 'O que você digitar aqui e as restrições do curso (nomes de atividades e seções, datas, grupos, notas) são enviados ao provedor de IA configurado no seu site. Os valores de campos de perfil não são enviados. Não inclua dados pessoais de estudantes.';
$string['ai_request_failed'] = 'A requisição à IA falhou. Tente novamente.';
$string['ai_send'] = 'Enviar';
$string['ai_usage'] = 'Assistente de restrições - {$a}';
$string['allsections'] = 'Todas as seções';
$string['alltypes'] = 'Todos os tipos';
$string['anygroup'] = 'Qualquer grupo';
$string['changedsinceopened'] = 'As suas outras alterações foram salvas, mas as restrições destas atividades ou seções mudaram depois que você abriu esta página, por isso ficaram como estavam: {$a}. Confira e salve de novo.';
$string['clearfilters'] = 'Limpar filtros';
$string['close'] = 'Fechar';
$string['completionself'] = 'A própria atividade';
$string['completionstate'] = 'Estado esperado';
$string['completionstate_complete'] = 'Concluída';
$string['completionstate_complete_fail'] = 'Concluída com reprovação';
$string['completionstate_complete_pass'] = 'Concluída com aprovação';
$string['completionstate_incomplete'] = 'Não concluída';
$string['conditionreadonly'] = 'Este tipo de restrição não pode ser editado aqui. Use as configurações da atividade ou seção para modificá-lo.';
$string['conditiontype_completion'] = 'Conclusão de atividade';
$string['conditiontype_date'] = 'Data';
$string['conditiontype_grade'] = 'Nota';
$string['conditiontype_group'] = 'Grupo';
$string['conditiontype_grouping'] = 'Agrupamento';
$string['conditiontype_nested'] = 'Grupo de restrição aninhado';
$string['conditiontype_playerhud'] = 'PlayerHUD';
$string['conditiontype_profile'] = 'Perfil do usuário';
$string['conditiontype_unknownname'] = 'Desconhecido ({$a})';
$string['dateafter'] = 'Liberar a partir de';
$string['datebefore'] = 'Restringir até';
$string['entrylocked'] = 'Seu papel não permite alterar estas restrições.';
$string['entryop_and'] = 'deve combinar tudo';
$string['entryop_label'] = 'Estudante';
$string['entryop_nand'] = 'não deve combinar tudo';
$string['entryop_nor'] = 'não deve combinar qualquer';
$string['entryop_or'] = 'deve combinar qualquer';
$string['entryop_suffix'] = 'do seguinte:';
$string['error_aipolicy'] = 'Você ainda não aceitou a política de uso de IA deste site. Recarregue a página e aceite-a para usar os recursos de IA.';
$string['error_completionself'] = 'Uma atividade não pode depender da própria conclusão. Escolha outra atividade ou remova esta restrição.';
$string['error_gradeself'] = 'Uma atividade não pode exigir uma nota nela mesma: nenhum estudante conseguiria abri-la para obter essa nota. Escolha outro item de nota ou remova esta restrição.';
$string['filterbysection'] = 'Filtrar por seção';
$string['filterbytype'] = 'Filtrar por tipo';
$string['gradeitemnotfound'] = 'Item de nota não encontrado (#{$a})';
$string['gradeitemself'] = 'A própria atividade ({$a})';
$string['grademax'] = 'Máximo (%)';
$string['grademin'] = 'Mínimo (%)';
$string['groupingnotfound'] = 'Agrupamento não encontrado (#{$a})';
$string['groupnotfound'] = 'Grupo não encontrado (#{$a})';
$string['heading_modules'] = 'Atividades e Recursos';
$string['heading_sections'] = 'Seções';
$string['itemop_eq'] = 'Exatamente (=)';
$string['itemop_gt'] = 'Mais de (>)';
$string['itemop_gte'] = 'Pelo menos (≥)';
$string['itemop_lt'] = 'Menos de (<)';
$string['nestedgroup_editlink'] = 'Editar nas configurações da atividade ↗';
$string['nocompletionactivities'] = 'Nenhuma atividade com acompanhamento de conclusão';
$string['nodateconditions'] = 'Nenhuma restrição de acesso foi encontrada neste curso.';
$string['nodateconditions_filtered'] = 'Nenhuma restrição de acesso corresponde ao filtro atual.';
$string['nogradeitems'] = 'Nenhum item de avaliação disponível';
$string['op_contains'] = 'Contém';
$string['op_doesnotcontain'] = 'Não contém';
$string['op_endswith'] = 'Termina com';
$string['op_isempty'] = 'Está vazio';
$string['op_isequalto'] = 'É igual a';
$string['op_isnotempty'] = 'Não está vazio';
$string['op_startswith'] = 'Começa com';
$string['playerhudclass'] = 'PlayerHUD (Classe RPG)';
$string['playerhudclassnotfound'] = 'Classe não encontrada (#{$a})';
$string['playerhudgamification'] = 'Gamificação habilitada';
$string['playerhuditem'] = 'PlayerHUD (Item)';
$string['playerhuditemdisabled'] = '{$a} (desativado)';
$string['playerhuditemnotfound'] = 'Item não encontrado (#{$a})';
$string['playerhuditemqty'] = 'Quantidade';
$string['playerhudlevel'] = 'PlayerHUD (Nível mínimo)';
$string['playerhudnoclasses'] = 'Nenhuma classe disponível';
$string['playerhudnoitems'] = 'Nenhum item disponível';
$string['pluginname'] = 'Unlocker — Restrições de Acesso';
$string['privacy:metadata'] = 'O relatório Unlocker não armazena dados pessoais. Ele apenas lê e atualiza as condições de acesso nas tabelas de estrutura do curso já existentes.';
$string['profilecustomfields'] = 'Campos de perfil personalizados';
$string['profilefieldnotfound'] = 'Campo de perfil não encontrado ({$a})';
$string['profilestandardfields'] = 'Campos padrão do estudante';
$string['profilevalue'] = 'Valor';
$string['removeallnoneeditable'] = 'Nenhuma das restrições visíveis pode ser removida: você não pode alterar essas atividades ou seções.';
$string['removeallvisible'] = 'Excluir todas as visíveis';
$string['removeallvisibleconfirm'] = 'Marcar {count} restrição(ões) visível(is) para remoção e salvar todas as alterações?';
$string['removecondition'] = 'Remover esta restrição';
$string['saveall'] = 'Salvar todas as alterações';
$string['savedsuccessfully'] = 'Condições de acesso atualizadas com sucesso.';
$string['search'] = 'Pesquisar';
$string['searchplaceholder'] = 'Pesquisar pelo nome da atividade...';
$string['section'] = 'Seção {$a}';
$string['showcondition'] = 'Exibir ao estudante';
$string['unlocker:editconditions'] = 'Editar condições de acesso em massa';
$string['unlocker:view'] = 'Visualizar relatório Unlocker';
$string['viewonly'] = 'Você pode ver estas restrições, mas não tem permissão para alterá-las.';
