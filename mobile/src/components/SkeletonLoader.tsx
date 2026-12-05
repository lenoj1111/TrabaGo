import React, { useEffect, useRef } from 'react';
import { Animated, StyleSheet, View } from 'react-native';
import { BORDER_RADIUS, COLORS, SPACING } from '../constants/theme';

interface SkeletonCardListProps {
  count?: number;
}

export function SkeletonCardList({ count = 4 }: SkeletonCardListProps) {
  const opacity = useRef(new Animated.Value(0.45)).current;

  useEffect(() => {
    const animation = Animated.loop(
      Animated.sequence([
        Animated.timing(opacity, {
          toValue: 0.9,
          duration: 750,
          useNativeDriver: true,
        }),
        Animated.timing(opacity, {
          toValue: 0.45,
          duration: 750,
          useNativeDriver: true,
        }),
      ])
    );
    animation.start();
    return () => animation.stop();
  }, [opacity]);

  return (
    <View style={styles.container}>
      {Array.from({ length: count }).map((_, index) => (
        <Animated.View key={index} style={[styles.card, { opacity }]}>
          <View style={styles.headerRow}>
            <View style={styles.avatar} />
            <View style={styles.headerLines}>
              <View style={[styles.line, { width: '68%', height: 14 }]} />
              <View style={[styles.line, { width: '44%', height: 11, marginTop: 8 }]} />
            </View>
          </View>
          <View style={styles.chipRow}>
            <View style={[styles.chip, { width: 88 }]} />
            <View style={[styles.chip, { width: 72 }]} />
            <View style={[styles.chip, { width: 96 }]} />
          </View>
          <View style={styles.footerRow}>
            <View style={[styles.line, { width: '32%', height: 10 }]} />
            <View style={[styles.line, { width: '24%', height: 12 }]} />
          </View>
        </Animated.View>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  container: {
    padding: SPACING.lg,
    gap: SPACING.md,
  },
  card: {
    backgroundColor: COLORS.white,
    borderRadius: BORDER_RADIUS.xl,
    padding: SPACING.lg,
    borderWidth: 1,
    borderColor: COLORS.borderLight,
  },
  headerRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: SPACING.md,
  },
  avatar: {
    width: 46,
    height: 46,
    borderRadius: BORDER_RADIUS.lg,
    backgroundColor: COLORS.slate200,
  },
  headerLines: {
    flex: 1,
  },
  line: {
    borderRadius: BORDER_RADIUS.xs,
    backgroundColor: COLORS.slate200,
  },
  chipRow: {
    flexDirection: 'row',
    gap: SPACING.sm,
    marginTop: SPACING.md,
  },
  chip: {
    height: 24,
    borderRadius: BORDER_RADIUS.full,
    backgroundColor: COLORS.slate100,
  },
  footerRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    marginTop: SPACING.md,
    paddingTop: SPACING.sm,
    borderTopWidth: 1,
    borderTopColor: COLORS.borderLight,
  },
});
