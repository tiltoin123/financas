import { inicializarAjudaInfo } from '../funcoes/ajuda-info.js'

inicializarAjudaInfo()

const tokenCsrf = document.querySelector('meta[name="csrf-token"]').content
let chaveConclusaoEmail = null
let consultaAlteracaoEmail = null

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
  if (resposta.success) {
    chaveConclusaoEmail = resposta.completionKey || null
    document.querySelector('#alterar-email').disabled = true
    iniciarConsultaAlteracaoEmail()
  }
})

const concluirAlteracaoEmail = async () => {
  const mensagem = document.querySelector('#mensagem-email')
  if (!chaveConclusaoEmail) {
    mensagem.textContent = 'Esta não é mais a tela que iniciou a troca. Cancele a solicitação e faça uma nova sem recarregar ou sair da página.'
    mensagem.dataset.sucesso = 'false'
    mensagem.hidden = false
    return false
  }

  const botao = document.querySelector('#verificar-email') || document.querySelector('#alterar-email')
  const resposta = await enviar(
    './concluir-alteracao-email.php',
    { completionKey: chaveConclusaoEmail },
    mensagem,
    botao
  )
  if (resposta.success) {
    chaveConclusaoEmail = null
    if (consultaAlteracaoEmail) clearInterval(consultaAlteracaoEmail)
    setTimeout(() => {
      window.location.href = '../login/index.php?email=' + encodeURIComponent(resposta.email)
    }, 1500)
    return true
  }
  return false
}

const verificarAlteracaoEmail = async () => {
  const mensagem = document.querySelector('#mensagem-email')
  try {
    const response = await fetch('./estado-alteracao-email.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': tokenCsrf
      },
      body: '{}'
    })
    const resposta = await response.json()
    if (!resposta.success) return
    if (resposta.state === 'confirmada') await concluirAlteracaoEmail()
    if (resposta.state === 'expirada') {
      mensagem.textContent = 'A validação do novo e-mail expirou. Cancele a solicitação e faça uma nova.'
      mensagem.dataset.sucesso = 'false'
      mensagem.hidden = false
      if (consultaAlteracaoEmail) clearInterval(consultaAlteracaoEmail)
    }
  } catch (error) {
    console.error(error)
  }
}

const iniciarConsultaAlteracaoEmail = () => {
  if (consultaAlteracaoEmail) clearInterval(consultaAlteracaoEmail)
  consultaAlteracaoEmail = setInterval(verificarAlteracaoEmail, 4000)
}

document.querySelector('#verificar-email')?.addEventListener('click', verificarAlteracaoEmail)

document.querySelector('#cancelar-email')?.addEventListener('click', async (ocorrencia) => {
  if (!confirm('Cancelar a alteração de e-mail pendente?')) return
  const resposta = await enviar('./cancelar-alteracao-email.php', {}, document.querySelector('#mensagem-email'), ocorrencia.currentTarget)
  if (resposta.success) {
    chaveConclusaoEmail = null
    if (consultaAlteracaoEmail) clearInterval(consultaAlteracaoEmail)
    setTimeout(() => window.location.reload(), 800)
  }
})