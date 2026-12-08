/** Labelled text input with hint and error text (labels on every input, spec 6.1). */
import type { Ref } from 'react';
import { StyleSheet, Text, TextInput, View } from 'react-native';
import type { TextInputInstance, TextInputProps } from 'react-native';
import { colors, fonts, radius, space, type } from '@/theme';

interface TextFieldProps extends Omit<TextInputProps, 'ref'> {
  ref?: Ref<TextInputInstance>;
  label: string;
  hint?: string;
  error?: string;
}

export function TextField({ label, hint, error, style, ref, ...input }: TextFieldProps) {
  return (
    <View style={styles.field}>
      <Text style={type.label}>{label}</Text>
      <TextInput
        ref={ref}
        accessibilityLabel={label}
        accessibilityHint={hint}
        placeholderTextColor={colors.muted}
        style={[
          styles.input,
          !!error && styles.inputError,
          input.editable === false && styles.readOnly,
          style,
        ]}
        {...input}
      />
      {error ? (
        <Text style={styles.error} accessibilityLiveRegion="polite">
          {error}
        </Text>
      ) : hint ? (
        <Text style={type.small}>{hint}</Text>
      ) : null}
    </View>
  );
}

const styles = StyleSheet.create({
  field: { gap: space(1) },
  input: {
    minHeight: 48,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: radius,
    paddingHorizontal: space(3),
    backgroundColor: colors.surface,
    fontFamily: fonts.regular,
    fontSize: 16,
    color: colors.text,
  },
  inputError: { borderColor: colors.danger },
  readOnly: { backgroundColor: colors.background, color: colors.muted },
  error: { fontFamily: fonts.regular, fontSize: 14, lineHeight: 20, color: colors.danger },
});
