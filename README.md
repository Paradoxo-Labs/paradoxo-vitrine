# Paradoxo Vitrine

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="assets/brand/png/vitrine-escura-800px.png">
  <img src="assets/brand/png/vitrine-clara-800px.png" alt="Paradoxo Vitrine — 02A / Deslocamento" width="320">
</picture>

Plugin WordPress **open-source (GPL-2.0-or-later)** e **100% gratuito** desenvolvido pela **Paradoxo Labs** para gerenciamento leve de espaços patrocinados, banners próprios e tags de mídia de terceiros — **compatível com cache de página**, **reserva de espaço para reduzir saltos de layout (CLS)** e **métricas leves agregadas**.

> **Versão atual:** `1.5.1` (marca 1.0.0 adotada; ainda não submetido ao diretório `wordpress.org/plugins/`). Consulte o [PLANO.md](PLANO.md) para o roadmap e princípios.

## Recursos implementados (1.5.1)

- **Nova marca 02A — Deslocamento** no painel, menu e relatório público, com SVGs oficiais em curvas, redução para celular e monocromia na impressão. Proveniência, versão e validação em [docs/marca.md](docs/marca.md).

- **CPT Vitrine** (`pxv_item`) no WP Admin para gerenciar campanhas sem editar código.
- **Gerenciador de espaços (`Vitrine → Espaços`)**: 8 espaços padrão (`topo_1`, `topo_2`, `meio_1`, `meio_2`, `interno_1`, `interno_2`, `lateral_1`, `lateral_2`), criação/remoção de espaços personalizados, filtro `pxv_slots` e inserção automática opcional em matérias (`is_single()`).
- **Shortcode e função de tema**: `[paradoxo_vitrine]` (usa `topo_1` por padrão), `[paradoxo_vitrine slot="..."]` ou `pxv_render_slot( 'topo_1' )`.
- **Dois tipos de criativo**:
  - **Imagem própria** (`<picture>` desktop + mobile opcional, `width`/`height` automáticos quando disponíveis na Biblioteca de Mídia, link `rel="sponsored noopener noreferrer"`, `alt`).
  - **Tag de terceiro** entregue intacta para auditoria (ex.: Metrike, AdSense, GAM), com `preconnect` único no `<head>` apenas para campanhas selecionadas ativas. Requer `unfiltered_html`.
- **Agendamento no fuso local do site**: datas de início e fim (`AAAA-MM-DD`, validadas contra datas impossíveis e ordem invertida), período aberto quando vazias e **data final inclusiva** (ativa até o fim do dia local).
- **Seleção determinística por dispositivo (cache-safe)**:
  - Não depende de User-Agent no servidor.
  - Em cada espaço, a campanha ativa mais recente marcada para `desktop` vence no desktop; a mais recente para `mobile` vence no mobile.
  - Campanhas marcadas como `all` servem como **fallback** apenas para o dispositivo que não possui campanha específica.
  - Quando só existe campanha `all`, é renderizado um único nó `.pxv-dev--all`.
  - Nunca são exibidos dois anúncios visíveis simultaneamente no mesmo espaço e dispositivo.
- **Métricas leves agregadas (`{prefix}pxv_daily`)**:
  - Coleta via `admin-ajax.php?action=pxv_hit` por padrão (funciona mesmo quando a REST API pública é bloqueada por plugins de segurança) e rota REST `POST /wp-json/paradoxo-vitrine/v1/hit`.
  - Valida evento, dispositivo, espaço, status publicado, ativação, janela de agendamento, associação campanha↔espaço e compatibilidade de dispositivo.
  - Controle de rajada em janela curta de 60 s via transients (configurável por `pxv_enable_rate_limit` e `pxv_rate_limit_max`) e verificação básica de `Origin` no mesmo host, **sem armazenar IP ou dados pessoais no banco**.
  - `IntersectionObserver` exige ≥ 50% do contêiner visível por 1 s contínuo e interrompe a contagem se a aba ficar oculta (`visibilitychange`) ou se o elemento sair da condição.
  - Fallback para `fetch(..., { keepalive: true })` apenas quando `sendBeacon` não está disponível ou retorna `false` (sem duplicar eventos).
- **Integração GA4 explicitamente opcional**: desativada por padrão para preservar a gestão de consentimento (CMP) do site. Ative via filtro `add_filter( 'pxv_enable_ga4', '__return_true' );`.
- **Relatórios no WP Admin (`Vitrine → Relatórios`)**: KPIs, gráfico SVG com eixo Y, filtro por período/campanha/espaço, exportação CSV e link público somente leitura por token (desativado por padrão, revogável).

## Comportamento importante e limites reais

1. **Contadores públicos não são auditoria de faturamento:** métricas enviadas pelo navegador podem ser afetadas por bloqueadores, perda de rede ou automação; nonce público não é proteção antifraude. Para faturamento auditado (ex.: mídia governamental), use um adserver independente (ex.: GAM, Metrike).
2. **Tags de terceiros em elementos ocultos:** ocultar um contêiner via CSS (`display: none`) impede a contagem interna de `impression`/`viewable` no `pxv-track.js`, mas **não impede o navegador de baixar e executar scripts de terceiros**. Prefira tags responsivas configuradas como `Todos` ou use espaços separados.
3. **Cliques em iframes externos e viewability do contêiner:** o rastreamento interno não enxerga cliques dentro de `<iframe>` de terceiros e observa apenas a caixa do espaço (`.pxv-slot`), não comprovando que o criativo externo terminou de carregar ou renderizar.
4. **Reserva de espaço (CLS):** para imagens da Biblioteca de Mídia, o plugin resolve e imprime `width`/`height` no `<picture>`/`<img>` com `max-width: 100%; height: auto;` (sem distorção ou cortes). Para tags externas ou imagens sem dimensões conhecidas, aplica `min-height` configurado no espaço — isso **reduz** saltos de layout, mas não garante CLS zero em tags que expandem dinamicamente.
5. **Cache de coleta vs. invalidação de veiculação:**
   - A **coleta de métricas** é sempre compatível com cache de página (zero escrita durante a geração do HTML).
   - A **atualização da veiculação** (ativar, pausar, editar, mudar espaço ou virada diária de agendamento) aciona automaticamente integrações detectadas: LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache e WP Fastest Cache, além da action pública `do_action( 'pxv_cache_purged', $reason )`.
   - Caches externos (Cloudflare, Varnish, Nginx FastCGI) **não são invalidados automaticamente**: ouça `pxv_cache_purged` ou defina um TTL adequado.
   - O evento `pxv_daily_rollover` usa **WP-Cron** (próximo à 00:01 no fuso do site), que depende de tráfego ou cron do sistema operacional para disparar no horário exato.
6. **Inserção automática no conteúdo (`inject_into_content`):** conta apenas parágrafos `<p>` de nível raiz (ignora `<p>` aninhados em `blockquote`, `div`, `figure`, listas, tabelas, `pre`, `script` e comentários Gutenberg). Ignora espaços já presentes manualmente no conteúdo. Se a matéria não tiver parágrafos suficientes para `after_p_N`, o espaço **não é inserido**.

## Requisitos

- WordPress 6.0+
- PHP 8.1+
- Zero dependências externas pagas.

## Licença

[GPL-2.0-or-later](https://www.gnu.org/licenses/gpl-2.0.html) — Paradoxo Labs.
