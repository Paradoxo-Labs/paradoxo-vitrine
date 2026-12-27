# Plano e Arquitetura — Paradoxo Vitrine (Open-Source)

**Produto:** Paradoxo Vitrine (`paradoxo-vitrine`) | **Prefixo:** `pxv_` | **Licença:** GPL-2.0-or-later | **Versão atual:** `1.5.0`
**Custo de operação:** R$ 0 (100% WordPress nativo + zero API paga).
**Primeiro caso real de validação:** portal de notícias (`andregomespb.com.br` em réplica local isolada — **zero dados de clientes** neste repositório).

## Histórico de Etapas

| Versão | Escopo | Status |
| --- | --- | --- |
| **v1.0 — Base** | CPT `pxv_item`, metaboxes (imagem própria + tag externa), 8 espaços padrão extensíveis via `pxv_slots`, agendamento início/fim, `preconnect` automático no `<head>`, shortcode `[paradoxo_vitrine]`, helper `pxv_render_slot()`, tabela agregada `{prefix}pxv_daily`, métricas e relatório por token. | Concluída |
| **v1.1–v1.2 — Painel e Marca** | Dashboard SVG com viewability e insights, identidade visual Paradoxo Labs (Carvão, Papel e Vermelho), link compartilhável desativado por padrão com revogação. | Concluída |
| **v1.3 — UX / a11y** | Encapsulamento CSS, foco visível, selects com chevron, eixo Y no gráfico, preview com dimensões reais e labels completos do CPT. | Concluída |
| **v1.4 — Espaços** | Tela `Vitrine → Espaços` para criar/remover espaços reutilizáveis e inserção automática em matérias (`the_content`). | Concluída |
| **v1.5 — Confiabilidade e Auditoria** | Corrige status pausado, seleção determinística por dispositivo, shortcode sem atributos, limite antes do agendamento, fuso local/validação de datas, integridade dos endpoints de métricas, scanner HTML de parágrafos, `width`/`height` automáticos, rastreamento MRC/aba oculta, GA4 opt-in, hook de purga de cache e alinhamento documental. | Concluída em branch (aguardando revisão) |

## Princípios de Arquitetura

1. **Performance e cache:** CSS/JS mínimos, zero jQuery, zero biblioteca externa pesada, coleta de métricas sempre compatível com cache de página (zero escrita durante a geração do HTML).
2. **Invalidação honesta:** mudanças de campanha/espaço e o rollover diário (`pxv_daily_rollover`) acionam integrações locais suportadas e o hook `pxv_cache_purged`. Caches externos (CDN/proxy) exigem integração própria ou TTL curto.
3. **Transparência com auditoria:** scripts de terceiros (ex.: Metrike, AdSense, GAM) são entregues exatamente como cadastrados — nunca modificados ou camuflados. Contadores públicos internos **não** substituem métricas auditadas de faturamento.
4. **Banco enxuto e privacidade:** métricas agregadas por dia (uma campanha rodando 1 ano gera ~730 linhas, não milhões), sem armazenamento de IP, cookie de rastreio ou dados pessoais.
5. **Reaproveitável:** qualquer tema WordPress pode registrar espaços via `add_filter( 'pxv_slots', ... )` ou `Vitrine → Espaços`.

## Próximos passos opcionais

- Bloco Gutenberg / Widget nativo para seleção visual de espaço.
- Testes automatizados em CI (PHPUnit + WP Test Suite) e execução formal do **Plugin Check**.
- Preparação de `.pot` / traduções e submissão futura ao `wordpress.org/plugins/`.
