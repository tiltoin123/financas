let ajudaAberta = null
let temporizadorAjuda = null
let ajudaInfoInicializada = false

export const fecharAjudaInfo = (ajuda = ajudaAberta) => {
  if (!ajuda) {
    return
  }

  const botao = ajuda.querySelector('.ajuda-info__botao')
  const balao = ajuda.querySelector('.ajuda-info__balao')

  balao?.classList.remove('ajuda-info__balao--visivel')
  botao?.setAttribute('aria-expanded', 'false')

  if (ajuda === ajudaAberta) {
    clearTimeout(temporizadorAjuda)
    temporizadorAjuda = null
    ajudaAberta = null
  }
}

export const mostrarAjudaInfo = (ajuda) => {
  if (!ajuda) {
    return
  }

  if (ajudaAberta && ajudaAberta !== ajuda) {
    fecharAjudaInfo(ajudaAberta)
  }

  clearTimeout(temporizadorAjuda)

  const botao = ajuda.querySelector('.ajuda-info__botao')
  const balao = ajuda.querySelector('.ajuda-info__balao')

  if (!botao || !balao) {
    return
  }

  balao.classList.add('ajuda-info__balao--visivel')
  botao.setAttribute('aria-expanded', 'true')
  ajudaAberta = ajuda
  temporizadorAjuda = setTimeout(() => fecharAjudaInfo(ajuda), 5000)
}

export const inicializarAjudaInfo = () => {
  if (ajudaInfoInicializada) {
    return
  }

  document.addEventListener('click', (event) => {
    const botao = event.target.closest('.ajuda-info__botao')

    if (!botao) {
      return
    }

    mostrarAjudaInfo(botao.closest('.ajuda-info'))
  })

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      fecharAjudaInfo()
    }
  })

  ajudaInfoInicializada = true
}