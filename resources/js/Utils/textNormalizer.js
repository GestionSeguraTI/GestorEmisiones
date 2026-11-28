export const transformText = (value, transform) => {
  if (typeof value !== 'string') return value;

  if (transform === 'uppercase') {
    return value.toLocaleUpperCase('es-EC');
  }

  return value;
};
