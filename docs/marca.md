# Marca Paradoxo Vitrine — adoção 1.0.0

## Origem e escopo

Identidade **02A — Deslocamento**, marca 1.0.0, adotada no plugin **1.5.1**
sobre a base 1.5.0 (`8ef251e394c36b1795872799be850f81b7dfacbf`).
Publicação dos mestres no Design e aplicação no plugin autorizadas pelo
proprietário na conversa de 27/12/2026.

**Fonte oficial e documentação completa:** repositório privado
`Paradoxo-Labs/paradoxo-design`, commit
`dae0c3767b49bccd38b1309b85ba66b6fe2508c6`.

- [Manual completo, fixado ao commit adotado](https://github.com/Paradoxo-Labs/paradoxo-design/blob/dae0c3767b49bccd38b1309b85ba66b6fe2508c6/docs/produtos/vitrine.md).
- [Todos os mestres e exportações da marca](https://github.com/Paradoxo-Labs/paradoxo-design/tree/dae0c3767b49bccd38b1309b85ba66b6fe2508c6/brand/products/vitrine).
- [Manifesto da cópia adotada](../assets/brand/manifest.json).

O manual completo e os arquivos mestres ficam no **paradoxo-design**.
Este documento registra apenas a adoção no consumidor: origem, aplicações,
exceções, verificação e retorno. Os links do Design exigem acesso ao repositório
privado; os ativos necessários ao plugin acompanham esta distribuição pública.

## Ativos e integridade

Foram copiados **14 arquivos**, sem alterar seus bytes, para `assets/brand/`:

| Pasta | Aplicação |
|---|---|
| `svg/` | Assinaturas clara, escura e monocromáticas; símbolos claro e escuro |
| `png/` | Assinaturas de 800 px para o README em temas claro/escuro |
| `icons/` | SVGs/PNGs escuros em 16, 32 e 48 px, para menu e relatório |

O manifesto informa o caminho de origem, SHA-256 e tamanho de cada arquivo,
além do commit central e da versão da marca. `.gitattributes` conserva os
SVGs em LF para impedir divergência de hashes entre Windows e Linux.
Não editar as cópias: alterar no Design, exportar, validar e adotar uma nova
versão deliberadamente.

Os arquivos de logo são **curvas vetoriais dos TTF oficiais**, sem textos ou
fontes externas. O nome usa **Syne 700** e o endosso **Space Mono 400**.
As duas fontes já existentes em `assets/fonts/` foram comparadas byte a byte
com as oficiais. Seus avisos OFL continuam preservados no mesmo diretório.
Mestres editáveis e demais resoluções permanecem no Design.

## Aplicação na interface

`PXV_Brand` centraliza a assinatura, os endereços versionados e os favicons.
O componente é usado na listagem/edição/criação de campanhas, em Espaços,
nos Relatórios do painel e no relatório público compartilhado.

- **Desktop:** assinatura escura em fundo carvão, SVG com proporção 605:200,
  exibido a 320 px de largura.
- **Celular até 480 px:** símbolo escuro com proporção 120:96, exibido a
  60 × 48 px, acompanhado de rótulo legível “Paradoxo Vitrine”. Isso evita
  comprimir o endosso institucional abaixo da escala de referência.
- **Impressão do relatório:** `<picture>` seleciona a assinatura monocromática
  preta. O cabeçalho passa a fundo branco e o botão de impressão é ocultado.
- **Menu WordPress:** símbolo em arquivo SVG de 16 px, com sua geometria
  ajustada à grade. O menu mostra o ícone em tamanho de referência.
- **Relatório público:** favicons PNG próprios em 16, 32 e 48 px. Nenhuma
  alteração é feita no favicon do site institucional ou nas páginas do tema.
- **README:** PNGs claro/escuro selecionados por `prefers-color-scheme`.

O antigo separador vertical e o ponto decorativo deixam de compor a marca.
Os três módulos, seus canais e a assimetria são preservados. A tipografia do
rótulo compacto é texto de interface, não uma reconstrução alternativa do logo.
As cores semânticas de sucesso, atenção e erro mantêm suas funções.

`pxv-brand.css` é carregado somente nas telas do plugin e no relatório
autônomo. O painel geral não recebe essa folha. O logo é imagem estática com
nome acessível “Paradoxo Vitrine”; o rótulo compacto redundante é ocultado
da árvore de acessibilidade. A imagem não adiciona uma parada de teclado.
Os links e botões existentes continuam com suas ações e foco.

Durante a validação mobile, a grade de Espaços foi ajustada com
`minmax(0, 1fr)` e `min-width: 0` nos cards para manter a rolagem da tabela
dentro do contêiner, sem expandir a página inteira.

Esta adoção altera apresentação e ativos. Não migra banco, muda campanhas,
reinventa funcionalidades, altera as métricas ou publica conteúdo no site.

## Verificação executada

Ambiente independente de produção: WordPress **7.2**, PHP **8.3.38**, MySQL 8,
Chrome **159.0.8154.113**, plugin 1.5.1, dados inteiramente fictícios.
WordPress foi instalado em contêiner próprio, sem copiar dados de clientes.
Imagem de teste: `wordpress@sha256:02ef7e6591ddaf2d34d17412c4b2119a49097a125739e59ff4cac4c7866e47e8`.

Verificações:

1. Ativação real do plugin no WordPress, com retorno de sucesso.
2. Sintaxe dos dez arquivos PHP e integridade dos 14 ativos via SHA-256.
3. SVGs de distribuição sem texto, scripts, manipuladores de evento ou recursos remotos.
4. Seis páginas em desktop 1440 × 1000 e celular 390 × 844: Campanhas,
   edição, criação, Espaços, Relatórios e relatório público. Resposta 200,
   uma única assinatura, imagem carregada e fonte responsiva esperada.
5. Ausência de transbordamento horizontal da página nos dois tamanhos;
   tabelas mantêm seu contêiner de rolagem.
6. Foco e sequência de teclado nas ações existentes dos cabeçalhos.
7. Três favicons no relatório e seleção do SVG monocromático no modo impressão.
8. Botão de impressão oculto ao imprimir; CSS de marca ausente no dashboard geral.
9. Ausência de exceções JavaScript durante os fluxos conferidos.

[Resultado estruturado](validacao-marca/resultado.json) e capturas:

- [Espaços — desktop](validacao-marca/espacos-desktop.png).
- [Espaços — celular](validacao-marca/espacos-mobile.png).
- [Relatório público — desktop](validacao-marca/publico-desktop.png).
- [Relatório público — celular](validacao-marca/publico-mobile.png).
- [Relatório público — impressão](validacao-marca/publico-impressao.png).

Essas evidências não comprovam acessibilidade integral, todas as versões de
WordPress/PHP ou todas as combinações de temas e plugins. O modo de impressão
foi conferido no navegador, sem prova de impressora física. Os testes não
atingiram o WordPress de produção.

Para repetir a integridade e a sintaxe:

```sh
python scripts/verify-brand.py
php -l includes/class-pxv-brand.php
php -l includes/class-pxv-admin.php
php -l includes/class-pxv-cpt.php
php -l includes/class-pxv-slots.php
php -l includes/class-pxv-share.php
php -l paradoxo-vitrine.php
git diff --check
```

Para repetir a interface: instalar o plugin em WordPress isolado, criar uma
campanha fictícia e ativar seu link compartilhado; abrir as seis telas acima
em desktop/celular; inspecionar as imagens, navegar pelas ações com Tab e
abrir a prévia de impressão do relatório. Não disparar eventos de teste em
campanhas de produção.

## Direitos, atualização e retorno

A licença GPL do código é preservada. As fontes seguem suas licenças OFL.
Os ativos de identidade identificam o produto da Paradoxo Labs; sua inclusão
no plugin não concede endosso institucional ou licença irrestrita para usar
a marca em outro produto. O repositório de Design mantém a referência de
direitos e governança.

Para atualizar: escolher commit explícito de Design, copiar apenas os ativos
usados, atualizar manifesto e este documento, verificar hashes e a interface,
e versionar no Git do consumidor. A versão da marca é independente da versão
do plugin; não substituir os arquivos silenciosamente por downloads de `main`.

Retorno: reverter o commit desta adoção no Git do plugin ou reinstalar a
versão 1.5.0 a partir do commit-base indicado acima, preservando os dados.
Nenhuma restauração de banco é necessária para desfazer esta mudança visual.
Enviar os fontes ao GitHub não instala automaticamente o pacote no WordPress
de produção; essa instalação segue o fluxo de atualização da hospedagem.
