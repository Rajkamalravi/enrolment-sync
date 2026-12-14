const STEPS = ['Upload CSV', 'Preview', 'Apply', 'Results'] as const

interface StepperProps {
  currentStep: number
}

export function Stepper({ currentStep }: StepperProps) {
  return (
    <ol className="stepper" aria-label="Import progress">
      {STEPS.map((step, index) => {
        const state =
          index < currentStep
            ? 'is-complete'
            : index === currentStep
              ? 'is-active'
              : ''

        return (
          <li key={step} className={`step ${state}`.trim()}>
            <span className="step__number" aria-hidden="true">
              {index < currentStep ? '✓' : index + 1}
            </span>
            <span className="step__label">{step}</span>
            {index === currentStep ? (
              <span className="sr-only">(current step)</span>
            ) : null}
          </li>
        )
      })}
    </ol>
  )
}
