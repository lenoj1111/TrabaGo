import React, { useState } from 'react';
import { Text, TouchableOpacity, View, StyleProp, TextStyle, StyleSheet } from 'react-native';

interface ExpandableTextProps {
  text?: string | null;
  limit?: number;
  style?: StyleProp<TextStyle>;
  toggleStyle?: StyleProp<TextStyle>;
}

export function ExpandableText({
  text,
  limit = 140,
  style,
  toggleStyle,
}: ExpandableTextProps) {
  const [expanded, setExpanded] = useState(false);
  const fullText = (text ?? '').trim();

  if (!fullText) {
    return null;
  }

  const needsTruncation = fullText.length > limit;
  const displayText =
    !needsTruncation || expanded
      ? fullText
      : `${fullText.slice(0, limit).trimEnd()}...`;

  return (
    <View>
      <Text style={style}>{displayText}</Text>
      {needsTruncation && (
        <TouchableOpacity
          onPress={() => setExpanded((prev) => !prev)}
          activeOpacity={0.7}
          style={styles.toggleBtn}
        >
          <Text style={[styles.toggleText, toggleStyle]}>
            {expanded ? 'See less' : 'See more...'}
          </Text>
        </TouchableOpacity>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  toggleBtn: {
    marginTop: 4,
    alignSelf: 'flex-start',
  },
  toggleText: {
    color: '#059669',
    fontWeight: '700',
    fontSize: 13,
  },
});

export default ExpandableText;
