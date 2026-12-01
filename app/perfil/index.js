const tokenCsrf = document.querySelector('meta[name="csrf-token"]').content

const enviar = async (url, dados, elementoMensagem, botao) => {
  elementoMensagem.hidden = true
  botao.disabled = true

  try {
    const response = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': tokenCsrf
      },
      body: JSON.stringify(dados)
    })
    const resposta = await response.json()
    elementoMensagem.textContent = resposta.message || 'Solicitação processada.'
    elementoMensagem.dataset.sucesso = resposta.success ? 'true' : 'false'
    elementoMensagem.hidden = false
    return resposta
  } catch (error) {
    console.error(error)
    elementoMensagem.textContent = 'Não foi possível concluir a solicitação.'
    elementoMensagem.dataset.sucesso = 'false'
    elementoMensagem.hidden = false
    return { success: false }
  } finally {
    botao.disabled = false
  }
}

document.querySelector('#salvar-nome')?.addEventListener('click', async (ocorrencia) => {
  const nome = document.querySelector('#nome')
  if (!nome.reportValidity()) return
  await enviar('./salvar-nome.php', { nome: nome.value }, document.querySelector('#mensagem-nome'), ocorrencia.currentTarget)
})

document.querySelector('#alterar-senha')?.addEventListener('click', async (ocorrencia) => {
  const senhaAtual = document.querySelector('#senha-atual').value
  const novaSenha = document.querySelector('#nova-senha').value
  const confirmacao = document.querySelector('#confirmacao-senha').value
  const mensagem = document.querySelector('#mensagem-senha')

  if (!senhaAtual || !novaSenha || !confirmacao) {
    mensagem.textContent = 'Preencha todos os campos da senha.'
    mensagem.dataset.sucesso = 'false'
    mensagem.hidden = false
    return
  }
  if (novaSenha !== confirmacao) {
    mensagem.textContent = 'As senhas informadas não são iguais.'
    mensagem.dataset.sucesso = 'false'
    mensagem.hidden = false
    return
  }

  const resposta = await enviar('./alterar-senha.php', { senhaAtual, novaSenha, confirmacao }, mensagem, ocorrencia.currentTarget)
  if (resposta.success) {
    setTimeout(() => { window.location.href = '../login/' }, 1200)
  }
})

document.querySelector('#alterar-email')?.addEventListener('click', async (ocorrencia) => {
  const novoEmail = document.querySelector('#novo-email').value
  const confirmacaoEmail = document.querySelector('#confirmacao-email').value
  const senhaAtual = document.querySelector('#senha-email').value
  const mensagem = document.querySelector('#mensagem-email')

  if (!novoEmail || !confirmacaoEmail || !senhaAtual) {
    mensagem.textContent = 'Preencha todos os campos do e-mail.'
    mensagem.dataset.sucesso = 'false'
    mensagem.hidden = false
    return
  }
  if (novoEmail.trim().toLowerCase() !== confirmacaoEmail.trim().toLowerCase()) {
    mensagem.textContent = 'Os e-mails informados não são iguais.'
    mensagem.dataset.sucesso = 'false'
    mensagem.hidden = false
    return
  }

  const resposta = await enviar(
    './solicitar-alteracao-email.php',
    { novoEmail, confirmacaoEmail, senhaAtual },
    mensagem,
    ocorrencia.currentTarget
  )
  if (resposta.success) setTimeout(() => window.location.reload(), 1200)
})

document.querySelector('#cancelar-email')?.addEventListener('click', async (ocorrencia) => {
  if (!confirm('Cancelar a alteração de e-mail pendente?')) return
  const resposta = await enviar('./cancelar-alteracao-email.php', {}, document.querySelector('#mensagem-email'), ocorrencia.currentTarget)
  if (resposta.success) setTimeout(() => window.location.reload(), 800)
})