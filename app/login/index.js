const loga = async () => {

  const email = document.querySelector('#email')?.value
  const senha = document.querySelector('#senha')?.value
  const mensagem = document.querySelector('#mensagem-login')

  if (!email || !senha) {
    alert('Preencha todos os campos')
    return
  }

  try {

    const response = await fetch('./login.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
    'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content
    },
      body: JSON.stringify({
        email,
        senha
      })
    })

    const data = await response.json()

    if (data.success) {
      window.location.href = '../home/index.php'
      return
    }

    mensagem.textContent = data.message || 'Não foi possível realizar o login.'
    mensagem.dataset.sucesso = 'false'
    mensagem.hidden = false

  } catch (error) {
    console.error(error)
    alert('Erro ao logar.')
  }
}

document.querySelector('#logar').addEventListener('click', loga)

const solicitarRedefinicao = async () => {
  const email = document.querySelector('#email')?.value
  const mensagem = document.querySelector('#mensagem-login')
  const botao = document.querySelector('#esqueci-senha')

  if (!email) {
    alert('Informe o e-mail da conta.')
    return
  }

  botao.disabled = true

  try {
    const response = await fetch('./solicitar-redefinicao.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content
      },
      body: JSON.stringify({ email })
    })
    const data = await response.json()

    mensagem.textContent = data.message || 'Solicitação processada.'
    mensagem.hidden = false
  } catch (error) {
    console.error(error)
    alert('Erro ao solicitar a redefinição de senha.')
  } finally {
    botao.disabled = false
  }
}

document.querySelector('#esqueci-senha').addEventListener('click', solicitarRedefinicao)