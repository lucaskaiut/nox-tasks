/** Esqueleto genérico de tela enquanto o código da rota carrega. */
export function ScreenSkeleton() {
  return (
    <div className="flex flex-col gap-3" aria-busy="true" aria-label="Carregando">
      <div className="h-11 animate-pulse rounded-full bg-ws-hover" />
      {Array.from({ length: 6 }, (_, index) => (
        <div key={index} className="h-18 animate-pulse rounded-ws-lg bg-ws-panel" />
      ))}
    </div>
  )
}
