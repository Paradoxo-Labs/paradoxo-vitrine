# Plano Completo — Paradoxo Vitrine (Open-Source)

**Produto:** Paradoxo Vitrine (`paradoxo-vitrine`) | **Prefixo:** `pxv_` | **Licença:** GPL-2.0-or-later
**Custo de operação:** R$ 0 (100% WordPress nativo + zero API paga).
**Primeiro caso real de validação:** portal de notícias (`andregomespb.com.br` na réplica local isolada — **zero dados de clientes** neste repositório).

## Roadmap em Etapas

| Versão | Escopo | Status |
| --- | --- | --- |
| **v0.1 — MVP Core** | Bootstrap do plugin, CPT `pxv_item`, metaboxes (Banner próprio + Tag de terceiro), 8 espaços padrão extensíveis via filtro `pxv_slots`, agendamento início/fim, filtro de dispositivo, `preconnect` automático único no `<head>`, shortcode `[paradoxo_vitrine]` e helper `pxv_render_slot()`. | **Concluída (base criada)** |
| **v0.2 — Métricas Cache-Safe** | Tabela própria agregada por dia (`{prefix}pxv_daily`: `date`, `item_id`, `slot`, `device`, `impressions`, `viewable`, `clicks`), endpoint REST leve (`POST /wp-json/paradoxo-vitrine/v1/hit`), JS mínimo (`IntersectionObserver` ≥ 50% por 1 s + `sendBeacon`), zero escrita durante geração HTML. | **Concluída** |
| **v0.3 — Relatórios no WP Admin** | Tela **Vitrine → Relatórios** com cards (Impressões, Visualizações reais, Cliques, CTR), filtros (Hoje, 7d, 30d, 90d, campanha, espaço, desktop/mobile), gráfico leve em SVG/HTML puro e exportação CSV. | **Concluída** |
| **v0.4 — Comercial e GA4** | Link público somente leitura por token (`/vitrine-relatorio/?token=...`) para enviar ao anunciante + opção de disparar eventos `pxv_view` / `pxv_click` no GA4 (`gtag`). | **Concluída** |
| **v1.0 — Publicação Aberta** | `readme.txt` no padrão WordPress.org, internacionalização (`load_plugin_textdomain`), revisão de segurança (WordPress Coding Standards / Plugin Check), release v1.0.0 no GitHub e submissão opcional ao `wordpress.org/plugins/`. | **Concluída** |

## Princípios de Arquitetura

1. **Performance primeiro:** CSS/JS mínimos, zero jQuery, zero biblioteca pesada externa, HTML 100% cacheável (LiteSpeed Cache, Cloudflare, Nginx FastCGI).
2. **Transparência com auditoria:** scripts de terceiros (ex.: Metrike, AdSense, GAM) são entregues exatamente como cadastrados — nunca modificados ou camuflados.
3. **Banco enxuto:** métricas sempre agregadas por dia (uma campanha rodando 1 ano gera ~730 linhas, não milhões).
4. **Reaproveitável:** qualquer tema ou site WordPress pode registrar seus próprios espaços via `add_filter( 'pxv_slots', ... )`.
5. **Privacidade:** zero coleta de IP, cookie de rastreio ou dado pessoal do visitante nas métricas internas.
