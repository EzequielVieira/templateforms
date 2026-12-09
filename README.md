# Template Forms: formulários nos modelos de chamado (GLPI 11)

Adiciona a aba **Formulário** aos modelos de chamado. Todo chamado criado a partir do
modelo, inclusive pelos **chamados recorrentes**, recebe uma cópia em branco para o
técnico responder.

## Instalação

1. Extraia a pasta `templateforms` dentro de `plugins/` do GLPI.
2. Em **Configurar > Plug-ins**, instale e ative.

Requer GLPI 11.0 e PHP 8.2 ou superior. Não altera arquivos do GLPI.

## Uso

1. Abra o modelo de chamado, aba **Formulário**, e cadastre as perguntas.
2. Em **Assistência > Chamados recorrentes**, escolha esse modelo.
3. No chamado gerado, o técnico responde na aba **Formulário**.

| Tipo | Observação |
|---|---|
| Texto curto, texto longo, data | |
| Número | Opcional: **mínimo**, **máximo** e **unidade** (°C, V, bar…). Fora da faixa, a resposta fica marcada como **não conforme**. Aceita vírgula decimal |
| Sim / Não / Não se aplica | Em **Resposta que indica problema**, escolha qual resposta é não conforme (padrão: Não) |
| Lista | Uma opção por linha |
| Caixa de seleção | Se for obrigatória, precisa estar marcada |

Em qualquer pergunta:

- **Permitir observação:** o técnico pode escrever um comentário junto da resposta.
- **Fotos:** não permitir, opcionais ou **obrigatória (pelo menos uma)**. As fotos viram
  documentos do chamado, ligados à pergunta. Foto obrigatória que falta conta como
  pendência, do mesmo jeito que uma resposta obrigatória vazia.

O topo da aba mostra quantas perguntas foram respondidas, o que ainda falta e os itens
não conformes. O relatório em PDF do [Técnico Móvel](https://github.com/EzequielVieira/tecnicomovel)
mostra as respostas com faixa esperada, observações e fotos de cada pergunta.

## Regras

- **Chamados criados à mão também recebem o formulário** quando usam o modelo. Evite
  colocar perguntas no modelo padrão da entidade, a menos que queira isso em todos.
- **O chamado guarda uma cópia.** Mudar o modelo só afeta chamados novos.
- **Bloqueio da solução** (opcional, ligado por padrão): com pergunta obrigatória sem
  resposta, o chamado não pode ser solucionado nem fechado.
- **Quem responde:** quem tem direito de atualizar chamados ou está atribuído (pessoa ou
  grupo). Os demais usuários da interface padrão só leem. O autoatendimento não vê a aba.
- Depois de solucionado, o formulário fica somente leitura. Se o chamado for reaberto,
  volta a ser editável.
- Cada alteração de resposta fica no histórico do chamado.
- Clonar um modelo não copia as perguntas. Use **Copiar as perguntas de outro modelo**.

## Tarefa automática

A recorrência depende da ação automática `RecurrentItems`. Ela vem no modo **GLPI**, que só
roda quando alguém navega no sistema. Em produção, use o modo **CLI** com o cron do servidor
(**Configurar > Ações automáticas**).

## Atualização

Substitua a pasta `templateforms` pela nova e, em **Configurar > Plug-ins**, clique em
**Atualizar** e depois em **Ativar**. Não desinstale: desinstalar apaga as respostas. A
atualização mantém perguntas e respostas e acrescenta as colunas novas.

No GLPI 11.0.6, o chamado aberto pela tela completa só guarda o modelo usado quando o modelo
vem do formulário. O plugin descobre o modelo pela categoria e pela entidade, como o GLPI faz
ao abrir a tela, para que o formulário também apareça nesses chamados. O cache das telas é
limpo na atualização.

## Desinstalação

**Desinstalar apaga as perguntas e todas as respostas.** Para só parar de usar, desative.

## Licença

GPL v3 ou superior.
