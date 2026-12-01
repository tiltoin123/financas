history.replaceState(null, '', './redefinir-senha.php')

const salvarNovaSenha = async () => {
  const token = document.querySelector('#token-redefinicao')?.value
  const senha = document.querySelector('#nova-senha')?.value
  const confirmacao = document.querySelector('#confirmacao-senha')?.value
  const botao = document.querySelector('#salvar-nova-senha')
  const mensagem = document.querySelector('#mensagem-redefinicao')

  if (!senha || !confirmacao) {
    mensagem.textContent = 'Preencha e confirme a nova senha.'
    mensagem.hidden = false
    return
  }

  if (senha !== confirmacao) {
    mensagem.textContent = 'As senhas informadas não são iguais.'
    mensagem.hidden = false
    return
  }

  botao.disabled = true

  try {
    const response = await fetch('./salvar-nova-senha.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content
      },
      body: JSON.stringify({ token, senha, confirmacao })
    })
    const data = await response.json()

    mensagem.textContent = data.message || 'Solicitação processada.'
    mensagem.hidden = false

    if (data.success) {
      setTimeout(() => {
        window.location.href = './index.php'
      }, 1500)
    }
  } catch (error) {
    console.error(error)
    mensagem.textContent = 'Erro ao redefinir a senha.'
    mensagem.hidden = false
  } finally {
    botao.disabled = false
  }
}

document.querySelector('#salvar-nova-senha')?.addEventListener('click', salvarNovaSenha)