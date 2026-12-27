=== Paradoxo Vitrine ===
Contributors: paradoxolabs
Tags: banners, ads, sponsors, analytics, lightweight
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.5.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Gerenciamento leve, gratuito e open-source de espaços patrocinados, banners próprios e tags de mídia — compatível com cache de página.

== Description ==

**Paradoxo Vitrine** é um plugin WordPress gratuito e open-source criado pela **Paradoxo Labs** para portais de notícias, blogs e sites de conteúdo que precisam gerenciar espaços patrocinados e tags de mídia de terceiros sem pesar no banco de dados nem quebrar a coleta com cache de página.

Principais recursos:

* **Espaços nomeados e extensíveis** via `Vitrine → Espaços` ou filtro `pxv_slots`, com inserção automática opcional em matérias (`is_single()`).
* **Dois tipos de criativo:** imagem própria responsiva (`<picture>` desktop/mobile com `width`/`height` automáticos quando disponíveis na Biblioteca de Mídia e link `rel="sponsored noopener noreferrer"`) ou tag de terceiro preservada intacta para auditoria (ex.: Metrike, AdSense, GAM).
* **Seleção determinística por dispositivo (cache-safe):** desktop e mobile específicos coexistem no mesmo espaço, com fallback automático para campanhas marcadas como `Todos` (`all`), sem detecção de User-Agent no servidor.
* **Preconnect automático no `<head>`** apenas para domínios das tags selecionadas ativas.
* **Reserva de espaço para reduzir CLS** (dimensões intrínsecas para imagens locais ou `min-height` configurável para tags externas).
* **Agendamento no fuso local do site** com validação de datas reais, ordem início/fim e **data final inclusiva**.
* **Métricas leves agregadas:** tabela diária (`pxv_daily`), `IntersectionObserver` (≥ 50% por 1s contínuo, pausado quando a aba fica oculta) e `sendBeacon` com fallback para `fetch` sem duplicação.
* **Privacidade:** zero armazenamento de IP, cookies ou dados pessoais no banco.
* **Relatórios no WP Admin** com filtros, gráfico SVG com eixo Y, exportação CSV e link público somente leitura por token (desativado por padrão e revogável).
* **GA4 explicitamente opcional:** desativado por padrão; habilite via filtro `pxv_enable_ga4` respeitando o consentimento (CMP) do site.

== Limitations ==

* Contadores públicos enviados pelo navegador não são métricas auditadas de faturamento.
* Ocultar elementos via CSS (`display: none`) não impede a execução de scripts de terceiros.
* Cliques dentro de `<iframe>` externos não podem ser capturados pelo plugin; a medição de viewability observa apenas a caixa do contêiner.
* A invalidação de cache de página cobre integrações locais suportadas (LiteSpeed Cache, WP Rocket, W3TC, WP Super Cache, WP Fastest Cache) e expõe o hook `pxv_cache_purged` para CDNs/proxies externos. A virada diária via WP-Cron depende de tráfego ou cron do sistema.
* Na inserção automática após o parágrafo `N`, apenas parágrafos `<p>` de nível raiz são contados; se não houver parágrafos suficientes, o espaço não é inserido.

== Installation ==

1. Envie a pasta `paradoxo-vitrine` para `/wp-content/plugins/` ou instale o `.zip` em **Plugins → Adicionar novo**.
2. Ative o plugin no painel **Plugins**.
3. Acesse **Vitrine** no menu lateral para cadastrar suas campanhas.
4. Exiba um espaço via shortcode `[paradoxo_vitrine]` (`topo_1` por padrão), `[paradoxo_vitrine slot="topo_1"]` ou no tema via `pxv_render_slot( 'topo_1' )`.

== Screenshots ==

1. Painel de relatórios com KPIs, gráfico SVG de evolução diária e divisão desktop/mobile.
2. Gerenciador de espaços personalizados e inserção automática em matérias.
3. Edição de campanha com seleção de dispositivo, preview de dimensões e link compartilhável opcional.

== Changelog ==

= 1.5.2 =
* Move todo JavaScript inline e atributos `onclick`/`onchange` do WP Admin para `assets/js/pxv-admin.js`.
* Remove `load_plugin_textdomain()` (carregamento automático de traduções pelo WordPress desde a versão 4.6).
* Adiciona `Tested up to: 7.2`, seção `Screenshots` no `readme.txt` e script `scripts/build-wporg-zip.sh` para gerar pacote limpo do WordPress.org.

= 1.5.1 =
* Adota a marca 02A — Deslocamento (identidade 1.0.0), com Syne 700 e Space Mono 400 em curvas nos SVGs oficiais.
* Unifica a assinatura em Campanhas, Espaços, Relatórios e relatório público; aplica ícone no menu, redução responsiva e versão monocromática para impressão.
* Registra os ativos adotados e seus hashes em assets/brand/manifest.json; manual de adoção em docs/marca.md.

= 1.5.0 =
* Corrige preservação do status pausado (`_pxv_active = '0'`) ao editar e salvar campanhas.
* Corrige seleção determinística por dispositivo com fallback para `all` (compatível com cache de página) e evita anúncios duplicados no mesmo dispositivo.
* Corrige shortcode `[paradoxo_vitrine]` sem atributos (quando o WordPress envia string vazia).
* Move filtragem de agendamento para a `WP_Query` para evitar que campanhas fora do período ocultem campanhas válidas.
* Padroniza datas e agendamento no fuso local do site (data final inclusiva) com validação de datas reais e ordem início/fim.
* Reforça endpoints de métricas (`admin-ajax` e REST): valida publicação, ativação, período, associação campanha↔espaço, dispositivo, `Origin`, rajada de 60s e erro real de gravação no banco (HTTP 500).
* Melhora `pxv-track.js`: pausa contagem quando a aba fica oculta, verifica visibilidade real, trata retorno `false` de `sendBeacon` com fallback sem duplicar e torna GA4 explicitamente opcional (`pxv_enable_ga4`).
* Substitui `explode('</p>')` por scanner HTML de parágrafos de nível raiz na inserção automática.
* Adiciona reserva de dimensões intrínsecas (`width`/`height`) para imagens locais da Biblioteca de Mídia.
* Adiciona invalidação opcional de cache de página para plugins suportados e evento diário `pxv_daily_rollover`.
* Alinha documentação, internacionalização e limites reais.

= 1.4.0 =
* Gerenciador de espaços personalizados (`Vitrine → Espaços`) e injeção automática em matérias (`the_content`).

= 1.3.0 =
* Refinamento de UX, acessibilidade, encapsulamento CSS, labels do CPT e eixo Y no gráfico de relatórios.

= 1.2.1 =
* Link compartilhável desativado por padrão com toggle e revogação de token.

= 1.2.0 =
* Identidade visual Paradoxo Labs aplicada no painel e relatório compartilhável.

= 1.1.0 =
* Painel de relatórios com gráfico SVG, viewability e insights.

= 1.0.0 =
* Versão inicial do plugin (CPT `pxv_item`, renderização, métricas agregadas e relatório por token).
