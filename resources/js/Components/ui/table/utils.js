export function valueUpdater(updaterOrValue, refValue) {
  refValue.value
    = typeof updaterOrValue === 'function'
      ? updaterOrValue(refValue.value)
      : updaterOrValue
}
